<?php

namespace App\Support;

/**
 * Format angka gaya Indonesia (titik ribuan, koma desimal) untuk tampilan.
 */
class Angka
{
    // Sel kosong ditandai "-", sama dengan konvensi tabel statistik BPS.
    public const KOSONG = '-';

    public static function bulat(int|float|string|null $nilai): string
    {
        return is_numeric($nilai) ? number_format((float) $nilai, 0, ',', '.') : self::KOSONG;
    }

    public static function desimal(int|float|string|null $nilai, int $digit = 2): string
    {
        return is_numeric($nilai) ? number_format((float) $nilai, $digit, ',', '.') : self::KOSONG;
    }

    public static function persen(int|float|string|null $nilai, int $digit = 1): string
    {
        return is_numeric($nilai) ? number_format((float) $nilai, $digit, ',', '.').'%' : self::KOSONG;
    }

    /** Galat dalam km ditampilkan sebagai meter agar mudah dibaca: 0,0982 km -> "98 m". */
    public static function meter(int|float|string|null $km, int $digit = 0): string
    {
        return is_numeric($km) ? number_format((float) $km * 1000, $digit, ',', '.').' m' : self::KOSONG;
    }

    public static function durasi(int|float|string|null $detik): string
    {
        if (! is_numeric($detik)) {
            return self::KOSONG;
        }
        $detik = (float) $detik;

        return match (true) {
            $detik >= 3600 => self::desimal($detik / 3600, 1).' jam',
            $detik >= 90 => self::desimal($detik / 60, 1).' menit',
            default => self::desimal($detik, 1).' detik',
        };
    }

    /** Ukuran berkas terbaca manusia, tanpa bergantung pada ekstensi intl: 113,5 KB. */
    public static function ukuranBerkas(int|float|string|null $byte): string
    {
        if (! is_numeric($byte)) {
            return self::KOSONG;
        }
        $byte = (float) $byte;
        foreach (['B', 'KB', 'MB', 'GB'] as $i => $satuan) {
            if ($byte < 1024 || $satuan === 'GB') {
                return number_format($byte, $i === 0 ? 0 : 1, ',', '.').' '.$satuan;
            }
            $byte /= 1024;
        }

        return self::KOSONG;
    }

    /** Nilai p: "< 0,0001" untuk nilai yang dibulatkan menjadi nol. */
    public static function nilaiP(int|float|string|null $p): string
    {
        if (! is_numeric($p)) {
            return self::KOSONG;
        }

        return (float) $p < 0.0001 ? '< 0,0001' : number_format((float) $p, 4, ',', '.');
    }

    /** Derajat desimal -> 05°45' LS / 105°30' BT, seperti label peta di notebook. */
    public static function lintang(float $derajat): string
    {
        return self::dms($derajat, 2).' '.($derajat < 0 ? 'Lintang Selatan' : 'Lintang Utara');
    }

    public static function bujur(float $derajat): string
    {
        return self::dms($derajat, 3).' '.($derajat < 0 ? 'Bujur Barat' : 'Bujur Timur');
    }

    private static function dms(float $derajat, int $lebar): string
    {
        $mutlak = abs($derajat);
        $d = (int) floor($mutlak);
        $m = (int) round(($mutlak - $d) * 60);
        if ($m === 60) {
            $d++;
            $m = 0;
        }

        return str_pad((string) $d, $lebar, '0', STR_PAD_LEFT).'°'.str_pad((string) $m, 2, '0', STR_PAD_LEFT)."'";
    }
}
