<?php

namespace App\Http\Controllers;

use App\Services\HasilNotebook;
use Illuminate\View\View;

/**
 * Panel Risiko Tabrakan (DCPA dan TCPA) di dalam dashboard utama.
 *
 * Semua angka dibaca dari hasil_notebook.json yang sama dengan panel lain:
 *   cpa.<koridor>.<metode>                 : CPA seluruh subset uji tiap pendekatan (jalankan_cpa notebook)
 *   perbandingan.<koridor>.cpa_bersama     : CPA kedua pendekatan pada lintasan uji bersama
 *   perbandingan.<koridor>.skenario_cpa    : pasangan kapal dari siapkan_skenario_cpa() dan _ambil_skenario()
 * Panel ini tidak menghitung ulang DCPA atau TCPA. Kurva jarak hanya menggambar posisi yang diekspor.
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
            ];
        }
        $ambang = (float) (data_get(collect($koridor)->first(), 'bersama.ambang_dcpa_m') ?? 500);

        return view('risiko.index', [
            'koridor' => $koridor,
            'metode' => $metode,
            'ambang' => $ambang,
            'utama' => $hasil->ambil('meta.kerangka.horizon_utama', config('msife.horizon_utama')),
            'dataHalaman' => [
                'ambang_m' => $ambang,
                'metode' => collect($metode)->map(fn ($m) => $m['nama'])->all(),
                'koridor' => collect($koridor)->map(fn ($k) => [
                    'nama' => $k['nama'],
                    'dt_s' => data_get($k, 'skenario.dt_s', 60),
                    'skenario' => data_get($k, 'skenario.skenario', []),
                    'bersama' => collect($k['bersama'])->only(array_keys($metode))->all(),
                ])->all(),
            ],
        ]);
    }
}
