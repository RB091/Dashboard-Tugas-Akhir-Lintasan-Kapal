<?php

namespace App\Http\Controllers;

use App\Services\HasilNotebook;
use Illuminate\View\View;

/**
 * Panel Risiko Tabrakan: Distance to Closest Point of Approach dan Time to Closest Point of Approach
 * dari prediksi posisi, di dalam dashboard utama.
 *
 * Semua angka dibaca dari hasil_notebook.json yang sama dengan panel lain:
 *   cpa.<koridor>.<metode>                 : CPA seluruh subset uji tiap pendekatan (jalankan_cpa notebook)
 *   perbandingan.<koridor>.cpa_bersama     : CPA kedua pendekatan pada lintasan uji bersama
 *   perbandingan.<koridor>.skenario_cpa    : pasangan kapal dari siapkan_skenario_cpa() dan _ambil_skenario()
 *   koridor.<koridor>                      : batas koridor, pelabuhan, dan label untuk peta dasar
 * Panel ini tidak menghitung ulang DCPA atau TCPA. Peta dan kurva jarak hanya menggambar posisi yang diekspor.
 */
class RisikoTabrakanController extends Controller
{
    public function __invoke(HasilNotebook $hasil): View
    {
        $metode = config('msife.metode');
        $koridor = [];
        foreach (config('msife.koridor') as $kunci => $atur) {
            $koridor[$kunci] = $atur + [
                'bersama' => (array) $hasil->ambil("perbandingan.{$kunci}.cpa_bersama", []),
                'subset' => (array) $hasil->ambil("cpa.{$kunci}", []),
                'skenario' => (array) $hasil->ambil("perbandingan.{$kunci}.skenario_cpa", []),
                'peta' => collect((array) $hasil->ambil("koridor.{$kunci}", []))
                    ->only(['bbox', 'garis_potong', 'pelabuhan', 'label_darat', 'label_laut'])->all(),
            ];
        }
        $ambang = (float) (data_get(collect($koridor)->first(), 'bersama.ambang_dcpa_m') ?? 500);
        $utama = $hasil->ambil('meta.kerangka.horizon_utama', config('msife.horizon_utama'));

        return view('risiko.index', [
            'koridor' => $koridor,
            'metode' => $metode,
            'ambang' => $ambang,
            'utama' => $utama,
            'dataHalaman' => [
                'ambang_m' => $ambang,
                'horizon' => $utama,
                'metode' => collect($metode)->map(fn ($m) => $m['nama'])->all(),
                'koridor' => collect($koridor)->map(fn ($k) => [
                    'nama' => $k['nama'],
                    'peta' => $k['peta'],
                    'dt_s' => data_get($k, 'skenario.dt_s', 60),
                    'radius_km' => data_get($k, 'skenario.radius_km', data_get($k, 'bersama.radius_km', 5)),
                    'skenario' => data_get($k, 'skenario.skenario', []),
                    'bersama' => collect($k['bersama'])->only(array_keys($metode))->all(),
                ])->all(),
            ],
        ]);
    }
}
