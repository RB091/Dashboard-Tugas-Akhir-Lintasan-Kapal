<?php

namespace App\Http\Controllers;

use App\Exceptions\GalatLayanan;
use App\Http\Requests\DaftarkanModelRequest;
use App\Http\Requests\UnggahModelRequest;
use App\Models\ModelTerlatih;
use App\Services\LayananInferensi;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Manajemen model terlatih. Tidak ada pelatihan di sini: berkas .pt hasil notebook
 * diunggah (atau didaftarkan dari folder storage), diperiksa oleh layanan Python,
 * lalu dipakai untuk inferensi.
 */
class ModelTerlatihController extends Controller
{
    public function index(LayananInferensi $layanan): View
    {
        $disk = $this->disk();
        $terdaftar = ModelTerlatih::pluck('berkas')->all();
        $ekstensi = config('msife.unggah.ekstensi_model');

        $belumTerdaftar = collect($disk->files(config('msife.folder.model')))
            ->filter(fn (string $p) => in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), $ekstensi, true))
            ->reject(fn (string $p) => in_array($p, $terdaftar, true))
            ->map(fn (string $p) => ['path' => $p, 'nama' => basename($p), 'ukuran' => $disk->size($p)])
            ->values();

        $sehat = $layanan->sehat();

        return view('model.index', [
            'daftar' => ModelTerlatih::orderBy('metode')->orderByDesc('aktif')->latest()->get()->groupBy('koridor'),
            'belumTerdaftar' => $belumTerdaftar,
            'layanan' => $sehat,
            'folderSama' => $sehat['hidup'] ? $layanan->folderSama() : null,
            'folderModel' => $disk->path(config('msife.folder.model')),
            'batasUnggah' => [
                'upload_max_filesize' => ini_get('upload_max_filesize'),
                'post_max_size' => ini_get('post_max_size'),
            ],
        ]);
    }

    public function store(UnggahModelRequest $request, LayananInferensi $layanan): RedirectResponse
    {
        $data = $request->validated();
        $berkas = $request->file('berkas');
        $sha = hash_file('sha256', $berkas->getRealPath());

        if ($kembar = ModelTerlatih::untuk($data['koridor'], $data['metode'])->where('sha256', $sha)->first()) {
            return back()->withInput()->withErrors(['berkas' => "Berkas ini sudah terdaftar sebagai \"{$kembar->nama}\"."]);
        }

        $nama = "{$data['koridor']}_{$data['metode']}_".Str::lower((string) Str::ulid())
            .'.'.strtolower($berkas->getClientOriginalExtension());
        $path = $berkas->storeAs(config('msife.folder.model'), $nama, config('msife.disk'));

        return $this->periksaLaluSimpan($layanan, $path, $berkas->getClientOriginalName(), $sha, $data, hapusBilaGagal: true);
    }

    /** Daftarkan berkas yang sudah disalin ke storage/app/private/model (mis. lewat scp). */
    public function daftarkan(DaftarkanModelRequest $request, LayananInferensi $layanan): RedirectResponse
    {
        $data = $request->validated();
        $path = $data['berkas'];
        $folder = config('msife.folder.model').'/';

        $sah = str_starts_with($path, $folder) && ! str_contains($path, '..')
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), config('msife.unggah.ekstensi_model'), true)
            && $this->disk()->exists($path)
            && ! ModelTerlatih::where('berkas', $path)->exists();
        if (! $sah) {
            return back()->withErrors(['daftarkan' => 'Berkas itu tidak ditemukan di folder model atau sudah terdaftar.']);
        }

        $sha = hash_file('sha256', $this->disk()->path($path));

        return $this->periksaLaluSimpan($layanan, $path, basename($path), $sha, $data, hapusBilaGagal: false);
    }

    public function show(ModelTerlatih $model): View
    {
        return view('model.tampil', ['model' => $model]);
    }

    public function aktifkan(ModelTerlatih $model): RedirectResponse
    {
        $model->aktifkan();

        return back()->with('berhasil', "\"{$model->nama}\" menjadi model bawaan {$model->namaMetode()} untuk {$model->namaKoridor()}.");
    }

    public function destroy(ModelTerlatih $model): RedirectResponse
    {
        $this->disk()->delete($model->berkas);
        $model->delete();

        // Bila yang dihapus adalah model bawaan, naikkan model terbaru berikutnya.
        if ($model->aktif && ($pengganti = ModelTerlatih::untuk($model->koridor, $model->metode)->latest()->first())) {
            $pengganti->aktifkan();
        }

        return redirect()->route('model.index')->with('berhasil', "Model \"{$model->nama}\" dihapus beserta berkasnya.");
    }

    private function periksaLaluSimpan(LayananInferensi $layanan, string $path, string $namaAsli, string $sha,
        array $data, bool $hapusBilaGagal): RedirectResponse
    {
        try {
            $metadata = $layanan->periksaModel($path);
        } catch (GalatLayanan $galat) {
            if ($hapusBilaGagal) {
                $this->disk()->delete($path);
            }

            return back()->withInput()->withErrors([$hapusBilaGagal ? 'berkas' : 'daftarkan' => $galat->getMessage()]);
        }

        $model = ModelTerlatih::create([
            'nama' => ($data['nama'] ?? null) ?: pathinfo($namaAsli, PATHINFO_FILENAME),
            'koridor' => $data['koridor'],
            'metode' => $data['metode'],
            'berkas' => $path,
            'nama_asli' => $namaAsli,
            'ukuran' => $this->disk()->size($path),
            'sha256' => $sha,
            'jumlah_klaster' => (int) ($metadata['jumlah_klaster'] ?? 0),
            'metadata' => $metadata,
            'catatan' => $data['catatan'] ?? null,
            'user_id' => request()->user()?->id,
        ]);

        $adaBawaan = ModelTerlatih::untuk($model->koridor, $model->metode)->aktif()->whereKeyNot($model->id)->exists();
        if (($data['aktifkan'] ?? false) || ! $adaBawaan) {
            $model->aktifkan();
        }

        return redirect()->route('model.show', $model)
            ->with('berhasil', "Model terbaca: {$model->jumlah_klaster} klaster. Siap dipakai untuk prediksi.");
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('msife.disk'));
    }
}
