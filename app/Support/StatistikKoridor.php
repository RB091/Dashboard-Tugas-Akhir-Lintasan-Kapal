<?php

namespace App\Support;

/**
 * Ringkasan angka satu koridor dari bagian "koridor.<kunci>" hasil_notebook.json.
 * Dipakai Beranda, Ringkasan, dan Koridor agar angka yang sama dihitung dengan cara yang sama.
 */
class StatistikKoridor
{
    /** Kelompok kode Navstatus, sama dengan KELOMPOK di sel "Status Navigasi" notebook. */
    public const KELOMPOK_NAVSTATUS = [
        'Bergerak' => [0, 7, 8, 11, 12],
        'Olah gerak terbatas' => [2, 3, 4],
        'Diam' => [1, 5, 6],
        'Cadangan/tak terdefinisi' => [9, 10, 13, 14, 15],
    ];

    public const NAMA_NAVSTATUS = [
        0 => 'under way using engine', 1 => 'at anchor', 2 => 'not under command',
        3 => 'restricted manoeuvrability', 4 => 'constrained by her draught', 5 => 'moored', 6 => 'aground',
        7 => 'engaged in fishing', 8 => 'under way sailing', 9 => 'reserved', 10 => 'reserved',
        11 => 'towing astern (regional)', 12 => 'pushing ahead / towing alongside (regional)',
        13 => 'reserved', 14 => 'AIS-SART / MOB / EPIRB', 15 => 'undefined (default)',
    ];

    public const NAMA_SMI = [
        0 => 'Tidak tersedia (bawaan)', 1 => 'Tidak sedang olah gerak khusus',
        2 => 'Sedang olah gerak khusus', 3 => 'Cadangan regional',
    ];

    public static function ringkas(array $k): array
    {
        $mmsi = (int) data_get($k, 'mentah.mmsi', 0);
        $titik = (int) data_get($k, 'mentah.titik', 0);
        $kapal = (array) data_get($k, 'kelas_kapal', []);
        $ganda = (int) ($kapal['A dan B'] ?? data_get($k, 'mmsi_dua_kelas', 0));

        return [
            'titik' => $titik,
            'titik_juta' => $titik / 1e6,
            'mmsi' => $mmsi,
            'mmsi_ganda' => $ganda,
            // MMSI yang tercatat di kedua kelas dihitung pada kelas A maupun B.
            'kapal_a_persen' => $mmsi ? (($kapal['A'] ?? 0) + $ganda) / $mmsi * 100 : null,
            'kapal_b_persen' => $mmsi ? (($kapal['B'] ?? 0) + $ganda) / $mmsi * 100 : null,
            'titik_a_persen' => data_get($k, 'kelas_titik_persen.A'),
            'titik_b_persen' => data_get($k, 'kelas_titik_persen.B'),
            // Navstatus, ROT, dan SMI kosong pada titik Kelas B dan titik berkelas tidak diketahui
            // (yang juga kosong seluruh variabel kinematiknya); persentasenya = isna() sel 27-28 notebook.
            'tanpa_nav_persen' => data_get($k, 'hilang_persen.Navstatus'),
            'tanpa_nav_titik' => (int) data_get($k, 'kelas_titik.B', 0) + (int) data_get($k, 'kelas_titik.Tidak diketahui', 0),
        ];
    }

    /** Proporsi kode Navstatus atau SMI (persen dari titik yang punya nilai). */
    public static function proporsi(array $k, string $variabel): array
    {
        $kode = (array) data_get($k, "{$variabel}.kode", []);
        $n = array_sum($kode) ?: 1;

        return collect($kode)->mapWithKeys(fn ($v, $c) => [(int) $c => $v / $n * 100])->sortKeys()->all();
    }

    /** Proporsi Navstatus per kelompok (Bergerak, Olah gerak terbatas, Diam, Cadangan). */
    public static function kelompokNavstatus(array $k): array
    {
        $p = self::proporsi($k, 'navstatus');

        return collect(self::KELOMPOK_NAVSTATUS)->map(fn ($kode) => array_sum(array_intersect_key($p, array_flip($kode))))->all();
    }
}
