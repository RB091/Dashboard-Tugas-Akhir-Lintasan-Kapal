<?php

namespace App\Http\Controllers;

use App\Exceptions\GalatLayanan;
use App\Http\Requests\JalankanPrediksiRequest;
use App\Models\ModelTerlatih;
use App\Models\Prediksi;
use App\Services\HasilNotebook;
use App\Services\LayananInferensi;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PrediksiController extends Controller
{
    public function index(Request $request, HasilNotebook $hasil): View
    {
        $koridor = (string) $request->query('koridor');
        $koridor = array_key_exists($koridor, config('msife.koridor')) ? $koridor : null;
        $horizon = array_map('floatval', (array) $hasil->ambil('meta.kerangka.horizon_menit', config('msife.horizon_menit')));

        return view('prediksi.index', [
            'daftar' => Prediksi::query()
                ->when($koridor, fn ($q) => $q->where('koridor', $koridor))
                ->latest()->paginate(12)->withQueryString(),
            'koridorDipilih' => $koridor,
            'adaModel' => ModelTerlatih::exists(),
            'adaContoh' => filled($hasil->ambil('contoh_prediksi')),
            'horizon' => $horizon,
            // Kanvas peta: lintasan uji riil dengan prediksi model notebook tiap horizon (contoh_prediksi).
            'dataHalaman' => [
                'koridor' => collect(config('msife.koridor'))->map(fn ($atur, $k) => [
                    'nama' => $atur['nama'],
                    'warna' => $atur['warna'],
                    'ada' => filled($hasil->ambil("contoh_prediksi.{$k}.lintasan")),
                    'peta' => collect((array) $hasil->ambil("koridor.{$k}", []))
                        ->only(['bbox', 'garis_potong', 'pelabuhan', 'label_darat', 'label_laut'])->all(),
                ])->all(),
                'url_contoh' => route('prediksi.contoh', ['koridor' => '__koridor__']),
                'horizon' => $horizon,
                'metode' => collect(config('msife.metode'))->map(fn ($m) => $m['nama'])->all(),
                'koridor_awal' => $koridor ?? array_key_first(config('msife.koridor')),
            ],
        ]);
    }

    /** Contoh prediksi multi-horizon satu koridor (bagian contoh_prediksi hasil_notebook.json) untuk kanvas peta. */
    public function contoh(HasilNotebook $hasil, string $koridor): JsonResponse
    {
        abort_unless(array_key_exists($koridor, config('msife.koridor')), 404);
        $isi = $hasil->ambil("contoh_prediksi.{$koridor}");
        abort_unless(filled($isi), 404);

        return response()->json($isi, 200, ['Cache-Control' => 'public, max-age=600'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function create(LayananInferensi $layanan): View
    {
        return view('prediksi.buat', [
            'model' => ModelTerlatih::orderByDesc('aktif')->latest()->get(),
            'berkasServer' => $this->berkasServer(),
            'layanan' => $layanan->sehat(),
            'bawaan' => config('msife.prediksi'),
        ]);
    }

    public function store(JalankanPrediksiRequest $request, LayananInferensi $layanan): RedirectResponse
    {
        $data = $request->validated();
        $disk = $this->disk();
        $unggahBaru = $data['sumber'] === 'unggah';

        if ($unggahBaru) {
            $berkas = $request->file('berkas');
            $namaAsli = $berkas->getClientOriginalName();
            $nama = Str::ulid().'_'.(Str::slug(pathinfo($namaAsli, PATHINFO_FILENAME), '_') ?: 'data')
                .'.'.strtolower($berkas->getClientOriginalExtension());
            $path = $berkas->storeAs(config('msife.folder.masukan'), $nama, config('msife.disk'));
        } else {
            $tersedia = collect($this->berkasServer())->keyBy('path');
            if (! $tersedia->has($data['berkas_server'])) {
                return back()->withInput()->withErrors(['berkas_server' => 'Berkas itu tidak ada lagi di server.']);
            }
            $path = $data['berkas_server'];
            $namaAsli = $tersedia[$path]['nama'];
        }

        $model = ModelTerlatih::findMany(array_filter($data['model']))->keyBy('metode');
        $daftarModel = [];
        foreach (config('msife.metode') as $kunci => $atur) {
            if ($model->has($kunci)) {
                $daftarModel[] = [
                    'kunci' => $kunci,
                    'label' => $atur['nama'],
                    'path' => $model[$kunci]->berkas,
                    'kolom_klaster' => $atur['kolom_klaster'],
                    'klaster_tetap' => isset($data['klaster'][$kunci]) ? (int) $data['klaster'][$kunci] : null,
                ];
            }
        }
        // Harus sama dengan OpsiMasuk di python-service/app.py.
        $opsi = [
            'langkah' => isset($data['langkah']) ? (int) $data['langkah'] : null,
            'interpolasi' => $data['interpolasi'],
            'ambang_gerak_m_per_menit' => (float) $data['ambang_gerak_m_per_menit'],
            'prakiraan_ujung' => $data['prakiraan_ujung'],
            'analisis_pengaruh' => $data['analisis_pengaruh'],
            'n_ulang_pengaruh' => (int) config('msife.prediksi.n_ulang_pengaruh'),
            'n_bootstrap' => (int) config('msife.prediksi.n_bootstrap'),
            'subset' => $data['subset'] ?? null,
            'maks_lintasan' => config('msife.prediksi.maks_lintasan'),
            'maks_jendela_rinci' => config('msife.prediksi.maks_jendela_rinci'),
        ];

        try {
            $hasil = $layanan->prediksi($daftarModel, $path, $opsi);
        } catch (GalatLayanan $galat) {
            if ($unggahBaru) {
                $disk->delete($path);
            }

            return back()->withInput()->withErrors(['layanan' => $galat->getMessage()]);
        }

        $pathHasil = config('msife.folder.hasil').'/'.Str::lower((string) Str::ulid()).'.json';
        $disk->put($pathHasil, json_encode($hasil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $prediksi = Prediksi::create([
            'judul' => $data['judul'] ?? pathinfo($namaAsli, PATHINFO_FILENAME),
            'koridor' => $data['koridor'],
            'nama_masukan' => $namaAsli,
            'berkas_masukan' => $path,
            'berkas_hasil' => $pathHasil,
            'model' => $model->map(fn (ModelTerlatih $m) => [
                'id' => $m->id, 'kunci' => $m->metode, 'nama' => $m->nama, 'berkas' => basename($m->berkas),
                'contoh' => $m->contoh, 'horizon_menit' => $m->horizonMenit(),
            ])->values()->all(),
            'opsi' => array_merge($opsi, [
                'langkah' => data_get($hasil, 'kerangka.langkah_jendela', $opsi['langkah']),
                'klaster' => array_filter($data['klaster'] ?? [], fn ($k) => $k !== null),
            ]),
            'ringkas' => [
                'metrik' => data_get($hasil, 'ringkas.metrik'),
                'berpasangan' => data_get($hasil, 'ringkas.berpasangan'),
                'ci95_ADE_bergerak' => data_get($hasil, 'ringkas.ci95_ADE_bergerak'),
                'ci95_selisih_cv' => data_get($hasil, 'ringkas.ci95_selisih_cv'),
                'haluan' => data_get($hasil, 'ringkas.haluan'),
                'pengaruh' => data_get($hasil, 'ringkas.pengaruh'),
                'n_bergerak' => data_get($hasil, 'ringkas.n_bergerak'),
                'kerangka' => data_get($hasil, 'kerangka'),
                'jumlah_peringatan' => count($hasil['peringatan'] ?? []),
            ],
            'jumlah_lintasan' => (int) data_get($hasil, 'ringkas.n_lintasan', 0),
            'jumlah_jendela' => (int) data_get($hasil, 'ringkas.n_jendela', 0),
            'durasi_detik' => data_get($hasil, 'durasi_detik'),
            'contoh' => $model->contains('contoh', true) || str_starts_with($path, config('msife.folder.contoh').'/'),
            'user_id' => $request->user()->id,
        ]);

        return redirect()->route('prediksi.show', $prediksi)
            ->with('berhasil', 'Prediksi selesai dalam '.number_format((float) $prediksi->durasi_detik, 2, ',', '.').' detik.');
    }

    public function show(Prediksi $prediksi): View
    {
        $hasil = app(\App\Services\HasilNotebook::class);

        return view('prediksi.tampil', [
            'prediksi' => $prediksi,
            'adaHasil' => $this->disk()->exists($prediksi->berkas_hasil),
            'dataHalaman' => [
                'koridor' => $prediksi->koridor,
                'url' => route('prediksi.data', $prediksi),
                'peta' => collect((array) $hasil->ambil("koridor.{$prediksi->koridor}", []))
                    ->only(['bbox', 'garis_potong', 'pelabuhan', 'label_darat', 'label_laut'])->all(),
            ],
        ]);
    }

    /** Berkas hasil lengkap (lintasan, jendela, prediksi) untuk digambar di peta. */
    public function data(Prediksi $prediksi): Response
    {
        abort_unless($this->disk()->exists($prediksi->berkas_hasil), 404);

        return response($this->disk()->get($prediksi->berkas_hasil), 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    public function destroy(Prediksi $prediksi): RedirectResponse
    {
        $disk = $this->disk();
        $disk->delete($prediksi->berkas_hasil);

        // Data unggahan dihapus bila tidak dipakai prediksi lain; berkas contoh dibiarkan.
        $masukan = (string) $prediksi->berkas_masukan;
        if (str_starts_with($masukan, config('msife.folder.masukan').'/')
            && ! Prediksi::where('berkas_masukan', $masukan)->whereKeyNot($prediksi->id)->exists()) {
            $disk->delete($masukan);
        }
        $prediksi->delete();

        return redirect()->route('prediksi.index')->with('berhasil', 'Prediksi dihapus.');
    }

    /** Berkas data yang sudah ada di server: contoh bawaan dan unggahan sebelumnya. */
    private function berkasServer(): array
    {
        $disk = $this->disk();
        $ekstensi = config('msife.unggah.ekstensi_data');
        $daftar = [];
        foreach ([config('msife.folder.contoh'), config('msife.folder.masukan')] as $folder) {
            foreach ($disk->files($folder) as $path) {
                if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $ekstensi, true)) {
                    continue;
                }
                $nama = basename($path);
                if (preg_match('/^[0-9a-hjkmnp-tv-z]{26}_(.+)$/i', $nama, $cocok)) {
                    $nama = $cocok[1];              // buang awalan ULID pada unggahan
                }
                $daftar[] = [
                    'path' => $path, 'nama' => $nama, 'folder' => $folder,
                    'ukuran' => $disk->size($path), 'diubah' => $disk->lastModified($path),
                ];
            }
        }

        return $daftar;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('msife.disk'));
    }
}
