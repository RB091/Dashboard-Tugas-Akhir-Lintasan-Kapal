<?php

namespace App\Support;

/**
 * Membaca dua tahap uji statistik notebook dari bagian "perbandingan.{koridor}".
 *
 * Tahap 1  uji_permanova : PERMANOVA (pusat sebaran) dan PERMDISP (dispersi) antara subset uji
 *                          MDS-DTW dan subset uji FDA-BFPCA, matriks jarak DTW, skbio.
 * Tahap 2  uji_dm        : Diebold-Mariano (dieboldmariano.dm_test, koreksi HLN) pada ADE per lintasan
 *                          kapal bergerak. Statistik positif berarti galat MDS-DTW lebih besar.
 */
class UjiStatistik
{
    public const ALPHA = 0.05;

    /**
     * Hasil DM satu horizon, atau null bila notebook belum mengujinya.
     *
     * @return array{statistik: float, p: float, n_lintasan: ?int, n_jendela: ?int, signifikan: bool, unggul: string}|null
     */
    public static function dm(?array $pasangan, string $horizon): ?array
    {
        $u = data_get($pasangan, 'uji_dm.horizon.'.$horizon);
        if (! is_numeric(data_get($u, 'statistik')) || ! is_numeric(data_get($u, 'p'))) {
            return null;
        }
        $b = data_get($pasangan, "horizon.{$horizon}.strata.bergerak");

        return [
            'statistik' => (float) $u['statistik'],
            'p' => (float) $u['p'],
            'n_lintasan' => data_get($u, 'n_lintasan', data_get($b, 'n_lintasan')),
            'n_jendela' => data_get($u, 'n_jendela', data_get($b, 'n_jendela')),
            'signifikan' => (float) $u['p'] < self::ALPHA,
            // d = galat MDS-DTW dikurangi galat FDA-BFPCA
            'unggul' => (float) $u['statistik'] > 0 ? 'fda_bfpca' : 'mds_dtw',
        ];
    }

    /** Parameter uji DM yang dipakai notebook (koreksi HLN, h, sisi). */
    public static function aturanDm(?array $pasangan): array
    {
        return [
            'hln' => (bool) data_get($pasangan, 'uji_dm.koreksi_hln', true),
            'h' => (int) data_get($pasangan, 'uji_dm.h', 1),
            'sisi' => data_get($pasangan, 'uji_dm.sisi', 'dua sisi'),
            'fungsi_galat' => data_get($pasangan, 'uji_dm.fungsi_galat', 'Average Displacement Error per lintasan'),
        ];
    }

    /**
     * PERMANOVA dan PERMDISP satu koridor. Baris pertama ("DTW ternormalisasi") menjadi acuan utama.
     *
     * @return array{tersedia: bool, n_permutasi: ?int, catatan: ?string, baris: array<int, array>, utama: ?array}
     */
    public static function sebaran(?array $pasangan): array
    {
        $u = (array) data_get($pasangan, 'uji_permanova', []);
        $baris = collect((array) ($u['jarak'] ?? []))
            ->filter(fn ($r) => is_numeric(data_get($r, 'p_permanova')) && is_numeric(data_get($r, 'p_permdisp')))
            ->map(fn ($r) => $r + [
                'permanova_signifikan' => (float) $r['p_permanova'] < self::ALPHA,
                'permdisp_signifikan' => (float) $r['p_permdisp'] < self::ALPHA,
            ])->values()->all();

        return [
            'tersedia' => ($u['status'] ?? null) === 'tersedia' && $baris !== [],
            'n_permutasi' => $u['n_permutasi'] ?? null,
            'catatan' => $u['catatan'] ?? null,
            'baris' => $baris,
            'utama' => $baris[0] ?? null,
        ];
    }

    /** Satu kalimat kesimpulan dan sumber perbedaannya dari pasangan PERMANOVA dan PERMDISP. */
    public static function kesimpulanSebaran(array $r): array
    {
        return match (true) {
            $r['permanova_signifikan'] && ! $r['permdisp_signifikan'] => [
                'Pusat sebaran kedua data uji berbeda, sedangkan keragamannya setara.',
                'Perbedaan terutama berasal dari pergeseran pusat, jadi selisih galat antarpendekatan perlu ditafsirkan hati-hati.',
            ],
            $r['permanova_signifikan'] && $r['permdisp_signifikan'] => [
                'Kedua data uji berbeda pada pusat maupun keragaman sebarannya.',
                'Perbedaan berasal dari pergeseran pusat dan sebaran sekaligus, jadi selisih galat perlu ditafsirkan hati-hati.',
            ],
            ! $r['permanova_signifikan'] && $r['permdisp_signifikan'] => [
                'Pusat kedua data uji setara, tetapi keragamannya berbeda.',
                'Perbedaan hanya berasal dari sebaran, bukan dari pergeseran pusat.',
            ],
            default => [
                'Kedua data uji setara pada pusat maupun keragaman sebarannya.',
                'Selisih galat antarpendekatan karena itu tidak disebabkan oleh perbedaan data uji.',
            ],
        };
    }
}
