<?php

namespace Tests\Unit;

use App\Services\HasilNotebook;
use App\Support\Angka;
use PHPUnit\Framework\TestCase;

class AngkaTest extends TestCase
{
    public function test_format_angka_gaya_indonesia(): void
    {
        $this->assertSame('2.373.385', Angka::bulat(2373385));
        $this->assertSame('0,098', Angka::desimal(0.0982, 3));
        $this->assertSame('73,8%', Angka::persen(73.8095, 1));
        $this->assertSame('98 m', Angka::meter(0.0982));
        $this->assertSame(Angka::KOSONG, Angka::desimal(null));
    }

    public function test_durasi_nilai_p_dan_ukuran_berkas(): void
    {
        $this->assertSame('23,0 menit', Angka::durasi(1382.27));
        $this->assertSame('20,9 detik', Angka::durasi(20.91));
        $this->assertSame('< 0,0001', Angka::nilaiP(0.0));
        $this->assertSame('0,0003', Angka::nilaiP(0.0003));
        $this->assertSame('113,5 KB', Angka::ukuranBerkas(116234));
    }

    public function test_koordinat_derajat_menit(): void
    {
        $this->assertSame("06°20' Lintang Selatan", Angka::lintang(-(6 + 20 / 60)));
        $this->assertSame("105°30' Bujur Timur", Angka::bujur(105.5));
        $this->assertSame("106°00' Bujur Timur", Angka::bujur(105.99999));
    }

    public function test_gabung_mengganti_daftar_secara_utuh(): void
    {
        $dasar = ['model' => ['sunda' => ['uji' => ['per_klaster' => [1, 2, 3], 'kurva' => null, 'n' => 5]]], 'meta' => ['a' => 1]];
        $baru = ['model' => ['sunda' => ['uji' => ['per_klaster' => [9], 'kurva' => ['model' => [0.1]]]]]];

        $hasil = HasilNotebook::gabung($dasar, $baru);

        $this->assertSame([9], $hasil['model']['sunda']['uji']['per_klaster']);
        $this->assertSame(['model' => [0.1]], $hasil['model']['sunda']['uji']['kurva']);
        $this->assertSame(5, $hasil['model']['sunda']['uji']['n']);
        $this->assertSame(['a' => 1], $hasil['meta']);
    }
}
