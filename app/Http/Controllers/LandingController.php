<?php

namespace App\Http\Controllers;

use App\Services\HasilNotebook;
use App\Support\StatistikKoridor;
use App\Support\UjiStatistik;
use Illuminate\View\View;

/**
 * Beranda: pengantar penelitian, indikator utama, peta geografis interaktif, karakteristik dua perairan,
 * alur penelitian, hasil utama, dan navigasi panel. Semua angka dibaca dari hasil_notebook.json yang sama
 * dengan panel lain. Data peta adalah cuplikan koordinat aktual (diperjarang agar halaman tetap ringan).
 */
class LandingController extends Controller
{
    /** Cuplikan lintasan hasil pengelompokan per pendekatan per koridor (diambil merata dari tiap klaster). */
    private const MAKS_LINTASAN_KLASTER = 60;

    /** Titik maksimal per cuplikan lintasan klaster. */
    private const MAKS_TITIK_KLASTER = 25;

    public function __invoke(HasilNotebook $hasil): View
    {
        $utama = $hasil->ambil('meta.kerangka.horizon_utama', config('msife.horizon_utama'));
        $horizon = array_map('floatval', (array) $hasil->ambil('meta.kerangka.horizon_menit', config('msife.horizon_menit')));
        $label = fn (float $m) => (fmod($m, 1.0) == 0.0 ? (int) $m : $m).' menit';

        $koridor = [];
        foreach (config('msife.koridor') as $kunci => $atur) {
            $k = (array) $hasil->ambil("koridor.{$kunci}", []);
            $pasangan = (array) $hasil->ambil("perbandingan.{$kunci}", []);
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
                'dm' => UjiStatistik::dm($pasangan, $utama),
                'sebaran' => UjiStatistik::sebaran($pasangan),
                'cpa' => (array) data_get($pasangan, 'cpa_bersama', []),
                'contoh' => $this->jendelaContoh($hasil, $kunci),
            ];
        }

        return view('landing', [
            'koridor' => $koridor,
            'meta' => $hasil->ambil('meta', []),
            'horizon' => $horizon,
            'utama' => $utama,
            'dataHalaman' => [
                'horizon' => $horizon,
                'utama' => $utama,
                'nama' => collect(config('msife.metode'))->map(fn ($m) => $m['nama'])->all(),
                'koridor' => collect($koridor)->map(fn ($k, $kunci) => [
                    'nama' => $k['nama'],
                    'warna' => $k['warna'],
                    'peta' => collect((array) $hasil->ambil("koridor.{$kunci}", []))->only(['bbox', 'garis_potong', 'pelabuhan'])->all(),
                    'klaster' => collect(config('msife.metode'))->mapWithKeys(fn ($m, $km) => [$km => $this->cuplikanKlaster($hasil, $kunci, $km)])->all(),
                    'uji' => $this->lintasanUji($hasil, $kunci),
                    'ade' => collect($horizon)->mapWithKeys(fn ($h) => [(string) $h => [
                        'mds_dtw' => $hasil->ambil("perbandingan.{$kunci}.horizon.".$label($h).'.strata.bergerak.ADE_mds'),
                        'fda_bfpca' => $hasil->ambil("perbandingan.{$kunci}.horizon.".$label($h).'.strata.bergerak.ADE_fda'),
                    ]])->all(),
                ])->all(),
            ],
        ]);
    }

    /** Cuplikan lintasan klaster, diambil bergiliran dari tiap klaster lalu diperjarang. */
    private function cuplikanKlaster(HasilNotebook $hasil, string $kunci, string $metode): array
    {
        $perKlaster = collect((array) $hasil->ambil("lintasan_klaster.{$kunci}.{$metode}", []))
            ->groupBy('cluster')->sortKeys()->map->values();
        $pilih = [];
        for ($i = 0; count($pilih) < self::MAKS_LINTASAN_KLASTER; $i++) {
            $tambah = false;
            foreach ($perKlaster as $klaster => $daftar) {
                if (isset($daftar[$i]) && count($pilih) < self::MAKS_LINTASAN_KLASTER) {
                    $pilih[] = ['k' => (int) $klaster, 'j' => $this->perjarang($daftar[$i]['jalur'] ?? [], self::MAKS_TITIK_KLASTER, 4)];
                    $tambah = true;
                }
            }
            if (! $tambah) {
                break;
            }
        }

        return array_values(array_filter($pilih, fn ($l) => count($l['j']) > 1));
    }

    /**
     * Lintasan uji bersama untuk peta: jalur aktual dan satu jendela kapal bergerak (perpindahan terbesar)
     * berisi riwayat enam menit, posisi aktual, serta prediksi kedua pendekatan untuk tiap horizon.
     */
    private function lintasanUji(HasilNotebook $hasil, string $kunci): array
    {
        $keluar = [];
        foreach ((array) $hasil->ambil("contoh_prediksi.{$kunci}.lintasan", []) as $l) {
            $j = collect($l['jendela'] ?? [])->where('bergerak', true)->sortByDesc('pindah_m')->first();
            $keluar[] = [
                'id' => $l['id'],
                'klaster' => $l['klaster'] ?? null,
                'jalur' => $this->perjarang($l['jalur'] ?? [], 120, 5),
                'jendela' => $j ? [
                    'waktu' => $j['waktu'] ?? null,
                    'konteks' => $j['konteks'] ?? [],
                    'asli' => $j['asli'] ?? [],
                    'prediksi' => $j['prediksi'] ?? [],
                ] : null,
            ];
        }

        return $keluar;
    }

    /** Jendela contoh untuk tahap pemodelan di alur penelitian: lintasan uji pertama dengan perpindahan terbesar. */
    private function jendelaContoh(HasilNotebook $hasil, string $kunci): ?array
    {
        $terbaik = null;
        foreach ((array) $hasil->ambil("contoh_prediksi.{$kunci}.lintasan", []) as $l) {
            foreach ((array) ($l['jendela'] ?? []) as $j) {
                if (($j['bergerak'] ?? false) && (! $terbaik || ($j['pindah_m'] ?? 0) > $terbaik['pindah_m'])) {
                    $terbaik = $j + ['id' => $l['id']];
                }
            }
        }

        return $terbaik;
    }

    /** Ambil paling banyak $maks titik secara merata (titik awal dan akhir tetap), dibulatkan $desimal angka. */
    private function perjarang(array $jalur, int $maks, int $desimal): array
    {
        $n = count($jalur);
        if ($n === 0) {
            return [];
        }
        $langkah = max(1, (int) ceil($n / $maks));
        $hasil = [];
        foreach ($jalur as $i => $p) {
            if ($i % $langkah === 0 || $i === $n - 1) {
                $hasil[] = [round((float) $p[0], $desimal), round((float) $p[1], $desimal)];
            }
        }

        return $hasil;
    }
}
