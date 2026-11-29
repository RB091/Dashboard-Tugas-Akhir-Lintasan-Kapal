<?php

namespace App\Http\Controllers;

use App\Services\HasilNotebook;
use Illuminate\View\View;

class PerbandinganController extends Controller
{
    public function __invoke(HasilNotebook $hasil, string $koridor = 'sunda'): View
    {
        abort_unless(array_key_exists($koridor, config('msife.koridor')), 404);

        $metode = config('msife.metode');
        $embedding = (array) $hasil->ambil("embedding.{$koridor}", []);
        $model = (array) $hasil->ambil("model.{$koridor}", []);
        $pasangan = (array) $hasil->ambil("perbandingan.{$koridor}", []);
        $lintasanKlaster = $hasil->ambil("lintasan_klaster.{$koridor}");
        $dataKoridor = (array) $hasil->ambil("koridor.{$koridor}", []);
        $horizon = array_map('floatval', (array) $hasil->ambil('meta.kerangka.horizon_menit', config('msife.horizon_menit')));
        $horizon = array_map(fn ($m) => (fmod($m, 1.0) == 0.0 ? (int) $m : $m), $horizon);
        $utama = $hasil->ambil('meta.kerangka.horizon_utama', config('msife.horizon_utama'));

        return view('perbandingan.index', [
            'kunci' => $koridor,
            'koridor' => config("msife.koridor.{$koridor}"),
            'metode' => $metode,
            'embedding' => $embedding,
            'model' => $model,
            'pasangan' => $pasangan,
            'cpa' => (array) $hasil->ambil("cpa.{$koridor}", []),
            'adaLintasanKlaster' => filled($lintasanKlaster),
            'meta' => $hasil->ambil('meta', []),
            'horizon' => array_map(fn ($m) => "{$m} menit", $horizon),
            'utama' => $utama,
            'dataHalaman' => [
                'kunci' => $koridor,
                'metode' => collect($metode)->map(fn ($m) => $m['nama'])->all(),
                'embedding' => collect($embedding)->map(fn ($e) => collect((array) $e)
                    ->only(['variansi_persen', 'evaluasi_min_anggota', 'min_anggota', 'klaster', 'n_lintasan'])->all())->all(),
                'kandidat' => collect($model)->map(fn ($m) => data_get($m, 'kandidat', []))->all(),
                'stride' => collect($model)->map(fn ($m) => data_get($m, 'stride', []))->all(),
                'terpilih' => collect($model)->map(fn ($m) => data_get($m, 'terpilih'))->all(),
                'uji' => collect($model)->map(fn ($m) => data_get($m, 'uji'))->all(),          // per horizon
                'kurva' => collect($model)->map(fn ($m) => data_get($m, 'kurva'))->all(),
                'horizon' => array_map(fn ($m) => "{$m} menit", $horizon),
                'utama' => $utama,
                'pasangan' => collect($pasangan)->only(['horizon', 'per_lintasan', 'per_lintasan_10_menit', 'status'])->all(),
                'lintasan_klaster' => $lintasanKlaster,
                'peta' => collect($dataKoridor)->only(['bbox', 'garis_potong', 'pelabuhan', 'label_darat', 'label_laut'])->all(),
                'interval_s' => data_get($hasil->ambil('meta'), 'kerangka.interval_s', 60),
            ],
        ]);
    }
}
