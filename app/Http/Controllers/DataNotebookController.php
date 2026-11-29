<?php

namespace App\Http\Controllers;

use App\Services\HasilNotebook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Memperbarui angka dashboard dari notebook tanpa menyentuh kode:
 * jalankan sel notebook/ekspor_dashboard.py, lalu unggah berkas JSON-nya di sini.
 */
class DataNotebookController extends Controller
{
    public function index(HasilNotebook $hasil): View
    {
        $utama = $hasil->ambil('meta.kerangka.horizon_utama', config('msife.horizon_utama'));
        $metode = collect(config('msife.metode'))->keys();
        $tersedia = [];
        foreach (array_keys(config('msife.koridor')) as $k) {
            $tersedia[$k] = [
                // Hasil uji per horizon (struktur notebook 1 menit: model.<koridor>.<metode>.uji.<label>).
                'horizon' => $metode->map(fn ($m) => count(array_filter(
                    (array) $hasil->ambil("model.{$k}.{$m}.uji", []), fn ($u) => is_array($u) && isset($u['metrik'])
                )))->min(),
                'kurva' => $metode->every(fn ($m) => filled($hasil->ambil("model.{$k}.{$m}.kurva.{$utama}"))),
                'pasangan' => $hasil->ambil("perbandingan.{$k}.status") === 'tersedia'
                    && filled($hasil->ambil("perbandingan.{$k}.horizon")),
                'lintasan_klaster' => filled($hasil->ambil("lintasan_klaster.{$k}")),
                'uji_dm' => count(array_filter((array) $hasil->ambil("perbandingan.{$k}.uji_dm.horizon", []),
                    fn ($u) => is_numeric(data_get($u, 'p')))),
                'uji_permanova' => $hasil->ambil("perbandingan.{$k}.uji_permanova.status") === 'tersedia',
            ];
        }

        return view('data.index', [
            'sumber' => $hasil->sumber(),
            'meta' => $hasil->ambil('meta', []),
            'tersedia' => $tersedia,
            'utama' => $utama,
        ]);
    }

    public function store(Request $request, HasilNotebook $hasil): RedirectResponse
    {
        $request->validate(
            ['berkas' => ['required', 'file', 'max:20480', 'extensions:json']],
            ['berkas.extensions' => 'Berkas harus .json hasil sel ekspor notebook.'],
        );

        try {
            $hasil->impor($request->file('berkas')->get());
        } catch (InvalidArgumentException $galat) {
            return back()->withErrors(['berkas' => $galat->getMessage()]);
        }

        return back()->with('berhasil', 'Data notebook diperbarui. Halaman Koridor dan Perbandingan kini memakai angka baru.');
    }

    public function destroy(HasilNotebook $hasil): RedirectResponse
    {
        $hasil->kembalikanBawaan();

        return back()->with('berhasil', 'Data dikembalikan ke bawaan project.');
    }

    public function unduh(HasilNotebook $hasil): JsonResponse
    {
        return response()->json($hasil->semua(), 200, [
            'Content-Disposition' => 'attachment; filename="hasil_notebook.json"',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
