<?php

namespace App\Http\Controllers;

use App\Services\HasilNotebook;
use App\Support\StatistikKoridor;
use App\Support\UjiStatistik;
use Illuminate\View\View;

/**
 * Beranda: peta hero penuh layar, alur riset (scrollytelling), dan indeks navigasi.
 * Semua angka dibaca dari hasil_notebook.json yang sama dengan halaman lain.
 */
class LandingController extends Controller
{
    private const MAKS_KAPAL_HERO = 4;

    public function __invoke(HasilNotebook $hasil): View
    {
        $utama = $hasil->ambil('meta.kerangka.horizon_utama', config('msife.horizon_utama'));
        $horizon = array_map('floatval', (array) $hasil->ambil('meta.kerangka.horizon_menit', config('msife.horizon_menit')));
        $label = fn (float $m) => (fmod($m, 1.0) == 0.0 ? (int) $m : $m).' menit';

        $koridor = [];
        foreach (config('msife.koridor') as $kunci => $atur) {
            $k = (array) $hasil->ambil("koridor.{$kunci}", []);
            $koridor[$kunci] = $atur + StatistikKoridor::ringkas($k) + [
                'kelas_titik_persen' => (array) data_get($k, 'kelas_titik_persen', []),
                'lintasan' => (array) data_get($k, 'lintasan', []),
                'jeda' => (array) data_get($k, 'jeda', []),
                'embedding' => collect(config('msife.metode'))->mapWithKeys(fn ($m, $km) => [$km => [
                    'n_klaster' => $hasil->ambil("embedding.{$kunci}.{$km}.n_klaster"),
                    'waktu_detik' => $hasil->ambil("embedding.{$kunci}.{$km}.waktu_detik"),
                    'klaster' => collect((array) $hasil->ambil("embedding.{$kunci}.{$km}.klaster", []))
                        ->pluck('total')->filter()->sortDesc()->values()->all(),
                ]])->all(),
                'pasangan' => $hasil->ambil("perbandingan.{$kunci}.horizon.{$utama}.strata.bergerak"),
                'dm' => UjiStatistik::dm((array) $hasil->ambil("perbandingan.{$kunci}", []), $utama),
                'horizon' => collect(config('msife.metode'))->mapWithKeys(fn ($m, $km) => [
                    $km => collect($horizon)->mapWithKeys(fn ($h) => [
                        (string) $h => $hasil->ambil("model.{$kunci}.{$km}.uji.".$label($h).'.metrik.bergerak.model.ADE_km'),
                    ])->filter(fn ($v) => is_numeric($v))->all(),
                ])->all(),
            ];
        }

        return view('landing', [
            'koridor' => $koridor,
            'meta' => $hasil->ambil('meta', []),
            'horizon' => $horizon,
            'utama' => $utama,
            'grafik' => $this->grafikHorizon($koridor, $horizon),
            'dataHalaman' => [
                'koridor' => collect($koridor)->map(fn ($k, $kunci) => [
                    'nama' => $k['nama'],
                    'warna' => $k['warna'],
                    'peta' => collect((array) $hasil->ambil("koridor.{$kunci}", []))->only(['bbox', 'garis_potong', 'pelabuhan'])->all(),
                    'jejak' => $this->jejakLatar($hasil, $kunci),
                    'kapal' => $this->kapalHero($hasil, $kunci),
                    'ade' => collect($horizon)->mapWithKeys(fn ($h) => [(string) $h => [
                        'mds' => $hasil->ambil("perbandingan.{$kunci}.horizon.".$label($h).'.strata.bergerak.ADE_mds'),
                        'fda' => $hasil->ambil("perbandingan.{$kunci}.horizon.".$label($h).'.strata.bergerak.ADE_fda'),
                    ]])->all(),
                ])->all(),
                'horizon' => $horizon,
                'metode' => collect(config('msife.metode'))->map(fn ($m) => $m['nama'])->all(),
            ],
        ]);
    }

    /** Cuplikan lintasan klaster (latar peta hero), diperjarang agar halaman tetap ringan. */
    private function jejakLatar(HasilNotebook $hasil, string $kunci): array
    {
        return collect((array) $hasil->ambil("lintasan_klaster.{$kunci}.mds_dtw", []))
            ->take(90)
            ->map(fn ($l) => collect($l['jalur'] ?? [])->filter(fn ($p, $i) => $i % 2 === 0)->values()->all())
            ->filter(fn ($j) => count($j) > 2)->values()->all();
    }

    /**
     * Kapal contoh untuk animasi hero: satu jendela bergerak per lintasan uji bersama, dengan
     * prediksi MSIFE kedua pendekatan untuk tiap horizon (dari bagian contoh_prediksi).
     */
    private function kapalHero(HasilNotebook $hasil, string $kunci): array
    {
        $kapal = [];
        foreach ((array) $hasil->ambil("contoh_prediksi.{$kunci}.lintasan", []) as $l) {
            $jendela = collect($l['jendela'] ?? []);
            $j = $jendela->where('bergerak', true)->sortByDesc('pindah_m')->first();
            if (! $j) {
                continue;
            }
            $kapal[] = [
                'id' => $l['id'],
                'jalur' => $l['jalur'] ?? [],
                'konteks' => $j['konteks'],
                'asli' => $j['asli'],
                'prediksi' => $j['prediksi'],
            ];
            if (count($kapal) >= self::MAKS_KAPAL_HERO) {
                break;
            }
        }

        return $kapal;
    }

    /**
     * Koordinat SVG grafik mini "ADE kapal bergerak menurut horizon" (babak 4 alur riset).
     * Dihitung di server agar tidak butuh JavaScript.
     */
    private function grafikHorizon(array $koridor, array $horizon): array
    {
        // kanan 36 px: label "10 mnt" di ujung sumbu X rata tengah, jadi butuh ruang setengah lebar teksnya
        [$lebar, $tinggi, $kiri, $kanan, $atas, $bawah] = [460, 280, 44, 36, 16, 34];
        $nilai = collect($koridor)->flatMap(fn ($k) => collect($k['horizon'])->flatten())->filter(fn ($v) => is_numeric($v));
        if ($nilai->isEmpty() || ! $horizon) {
            return [];
        }
        $maksX = max($horizon);
        $maksY = max(0.1, ceil($nilai->max() * 10) / 10);
        $x = fn ($m) => round($kiri + ($m / $maksX) * ($lebar - $kiri - $kanan), 1);
        $y = fn ($v) => round($tinggi - $bawah - ($v / $maksY) * ($tinggi - $atas - $bawah), 1);

        $garis = [];
        foreach ($koridor as $kunci => $k) {
            foreach ($k['horizon'] as $metode => $titik) {
                if (! $titik) {
                    continue;
                }
                $garis[] = [
                    'warna' => $k['warna'],
                    'putus' => $metode === 'fda_bfpca',
                    'label' => $k['nama'].', '.config("msife.metode.{$metode}.nama"),
                    'titik' => collect($titik)->map(fn ($v, $m) => ['x' => $x((float) $m), 'y' => $y($v), 'menit' => (float) $m, 'nilai' => $v])->values()->all(),
                ];
            }
        }
        $langkahY = $maksY <= 0.4 ? 0.1 : 0.2;

        return [
            'lebar' => $lebar, 'tinggi' => $tinggi, 'kiri' => $kiri, 'kanan' => $kanan, 'atas' => $atas, 'bawah' => $bawah,
            'garis' => $garis,
            'sumbuX' => array_map(fn ($m) => ['x' => $x($m), 'label' => $m], $horizon),
            'sumbuY' => array_map(fn ($v) => ['y' => $y($v), 'label' => $v], range(0, $maksY + 1e-9, $langkahY)),
        ];
    }
}
