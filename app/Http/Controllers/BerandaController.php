<?php

namespace App\Http\Controllers;

use App\Models\ModelTerlatih;
use App\Models\Prediksi;
use App\Services\HasilNotebook;
use App\Support\StatistikKoridor;
use Illuminate\View\View;

/** Halaman Ringkasan (rute 'beranda', /ringkasan). */
class BerandaController extends Controller
{
    public function __invoke(HasilNotebook $hasil): View
    {
        // Pembanding utama kedua pendekatan (HORIZON "10 menit" di notebook).
        $utama = $hasil->ambil('meta.kerangka.horizon_utama', config('msife.horizon_utama'));

        $ringkasan = [];
        foreach (config('msife.koridor') as $kunci => $koridor) {
            $k = (array) $hasil->ambil("koridor.{$kunci}", []);
            $ringkasan[$kunci] = [
                'nama' => $koridor['nama'],
                'warna' => $koridor['warna'],
                'statistik' => StatistikKoridor::ringkas($k),
                'pasangan' => $hasil->ambil("perbandingan.{$kunci}.horizon.{$utama}"),
                'status_pasangan' => $hasil->ambil("perbandingan.{$kunci}.status"),
                // dua tahap uji statistik: PERMANOVA/PERMDISP dan Diebold-Mariano
                'uji_statistik' => collect((array) $hasil->ambil("perbandingan.{$kunci}", []))
                    ->only(['horizon', 'uji_dm', 'uji_permanova'])->all(),
                'mentah' => $hasil->ambil("koridor.{$kunci}.mentah"),
                'lintasan' => $hasil->ambil("koridor.{$kunci}.lintasan"),
                'embedding' => collect(config('msife.metode'))->mapWithKeys(fn ($m, $km) => [
                    $km => $hasil->ambil("embedding.{$kunci}.{$km}"),
                ])->all(),
                'uji' => collect(config('msife.metode'))->mapWithKeys(fn ($m, $km) => [
                    $km => $hasil->ambil("model.{$kunci}.{$km}.uji.{$utama}"),
                ])->all(),
                'uji_horizon' => collect(config('msife.metode'))->mapWithKeys(fn ($m, $km) => [
                    $km => $hasil->ambil("model.{$kunci}.{$km}.uji", []),
                ])->all(),
            ];
        }

        $dataHalaman = [
            'metode' => collect(config('msife.metode'))->map(fn ($m) => $m['nama'])->all(),
            'utama' => $utama,
            'koridor' => collect($ringkasan)->map(fn ($r, $k) => [
                'nama' => $r['nama'],
                'horizon' => collect($r['uji_horizon'])->map(fn ($u) => collect((array) $u)->map(fn ($h) => [
                    'menit' => data_get($h, 'menit'),
                    'ADE_km' => data_get($h, 'metrik.bergerak.model.ADE_km'),
                    'cv_ADE_km' => data_get($h, 'metrik.bergerak.cv.ADE_km'),
                    'ci95' => data_get($h, 'ci95_ADE_bergerak'),
                ])->sortBy('menit')->values())->all(),
                'waktu' => [
                    'mds_dtw' => data_get($r, 'embedding.mds_dtw.waktu_detik'),
                    'fda_bfpca' => data_get($r, 'embedding.fda_bfpca.waktu_detik'),
                ],
                'peta' => $this->dataPeta($hasil, $k),
            ])->all(),
        ];

        return view('beranda', [
            'dataHalaman' => $dataHalaman,
            'ringkasan' => $ringkasan,
            'utama' => $utama,
            'meta' => $hasil->ambil('meta', []),
            'sumber' => $hasil->sumber(),
            'modelAktif' => ModelTerlatih::aktif()->get()->groupBy('koridor'),
            'prediksiTerbaru' => Prediksi::latest()->limit(4)->get(),
        ]);
    }

    /** Bagian data koridor yang dibutuhkan peta (batas, garis potong, label). */
    private function dataPeta(HasilNotebook $hasil, string $koridor): array
    {
        return collect((array) $hasil->ambil("koridor.{$koridor}", []))
            ->only(['bbox', 'garis_potong', 'pelabuhan', 'label_darat', 'label_laut'])->all();
    }
}
