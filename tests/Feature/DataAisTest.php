<?php

namespace Tests\Feature;

use App\Services\DataAis;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Data Explorer AIS di panel Koridor: paginasi server, pencarian MMSI, filter koridor dan tanggal. */
class DataAisTest extends TestCase
{
    private string $berkas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->berkas = tempnam(sys_get_temp_dir(), 'ais').'.sqlite';
        touch($this->berkas);
        config(['database.connections.ais.database' => $this->berkas]);
        DB::purge('ais');
        $db = DB::connection('ais');
        foreach (DataAis::SKEMA as $sql) {
            $db->statement($sql);
        }
        // dua lintasan Sunda (satu kapal dua segmen) dan satu lintasan Madura, 1 menit per titik
        $lintasan = [
            [1, 1, '525001125_1', 525001125, 1785542400, 1785542400 + 60 * 11, 12],    // 2026-08-01 00:00
            [2, 1, '525001125_2', 525001125, 1785715200, 1785715200 + 60 * 2, 3],      // 2026-08-03 00:00
            [3, 2, '355106000_1', 355106000, 1785542400, 1785542400 + 60 * 4, 5],
        ];
        foreach ($lintasan as [$id, $k, $kode, $mmsi, $mulai, $selesai, $n]) {
            $db->table('lintasan')->insert(compact('id', 'kode', 'mmsi') + ['koridor' => $k, 'waktu_mulai' => $mulai, 'waktu_selesai' => $selesai, 'n_titik' => $n]);
            for ($i = 0; $i < $n; $i++) {
                $db->table('titik')->insert(['koridor' => $k, 'waktu' => $mulai + 60 * $i, 'lintasan_id' => $id,
                    'lat' => -5987654 + $i, 'lon' => 105876543, 'sog' => 103, 'cog' => 678]);
            }
        }
        $meta = [
            'sunda' => ['n_titik' => 15, 'n_kapal' => 1, 'n_lintasan' => 2, 'waktu_min' => 1785542400, 'waktu_max' => 1785715320, 'berkas' => 'sunda.parquet'],
            'madura' => ['n_titik' => 5, 'n_kapal' => 1, 'n_lintasan' => 1, 'waktu_min' => 1785542400, 'waktu_max' => 1785542640, 'berkas' => 'madura.parquet'],
            'semua' => ['n_titik' => 20, 'n_kapal' => 2, 'n_lintasan' => 3, 'waktu_min' => 1785542400, 'waktu_max' => 1785715320],
        ];
        foreach ($meta as $kunci => $nilai) {
            $db->table('meta')->insert(['kunci' => $kunci, 'nilai' => json_encode($nilai)]);
        }
    }

    protected function tearDown(): void
    {
        DB::purge('ais');
        @unlink($this->berkas);
        parent::tearDown();
    }

    public function test_halaman_pertama_dan_paginasi(): void
    {
        $this->getJson('/koridor/data-ais')->assertOk()
            ->assertJsonPath('rekaman', 20)->assertJsonPath('kapal', 2)->assertJsonPath('koridor', 2)
            ->assertJsonPath('halaman_total', 2)->assertJsonCount(10, 'baris')
            ->assertJsonPath('baris.0.mmsi', 525001125)->assertJsonPath('baris.0.waktu', '2026-08-01 00:00:00')
            ->assertJsonPath('baris.0.lat', -5.987654)->assertJsonPath('baris.0.sog', 10.3);
        $this->getJson('/koridor/data-ais?halaman=2')->assertOk()->assertJsonCount(10, 'baris')->assertJsonPath('halaman', 2);
        $this->getJson('/koridor/data-ais?per=50')->assertOk()->assertJsonCount(20, 'baris')->assertJsonPath('halaman_total', 1);
        $this->getJson('/koridor/data-ais?halaman=99')->assertOk()->assertJsonPath('halaman', 2);   // dibatasi ke halaman terakhir
    }

    public function test_filter_koridor_mmsi_dan_tanggal_mengubah_ringkasan(): void
    {
        $this->getJson('/koridor/data-ais?koridor=madura')->assertOk()
            ->assertJsonPath('rekaman', 5)->assertJsonPath('kapal', 1)->assertJsonPath('koridor', 1)
            ->assertJsonPath('baris.0.koridor', 'madura');
        $this->getJson('/koridor/data-ais?q=3551')->assertOk()->assertJsonPath('rekaman', 5)->assertJsonPath('baris.0.mmsi', 355106000);
        $this->getJson('/koridor/data-ais?q=525001125_2')->assertOk()->assertJsonPath('rekaman', 3)->assertJsonPath('lintasan', 1);
        $this->getJson('/koridor/data-ais?q=52')->assertOk()->assertJsonPath('rekaman', 20);            // kurang dari 3 angka diabaikan
        $this->getJson('/koridor/data-ais?q=525*')->assertOk()->assertJsonPath('rekaman', 15);          // karakter GLOB dibuang
        $this->getJson('/koridor/data-ais?mulai=2026-08-03&selesai=2026-08-03')->assertOk()
            ->assertJsonPath('rekaman', 3)->assertJsonPath('kapal', 1)->assertJsonPath('lintasan', 1);
        $this->getJson('/koridor/data-ais?q=999999')->assertOk()->assertJsonPath('rekaman', 0)->assertJsonCount(0, 'baris');
    }

    public function test_panel_koridor_menampilkan_data_explorer(): void
    {
        $this->get('/koridor')->assertOk()
            ->assertSee('Data Explorer AIS')->assertSee('Eksplorasi data pergerakan kapal pada Selat Sunda dan Selat Madura.')
            ->assertSee('data-ais-form', false)->assertSee('Cari MMSI atau ID lintasan')->assertSee('Reset filter')
            ->assertSee('Lihat seluruh data')->assertSee('525001125_1')->assertSee('2026-08-01 00:00:00')
            ->assertSee('Menampilkan rekaman 1 sampai 10 dari 20.')->assertSee('Halaman 1 dari 2')
            ->assertSee('Statistik lengkap data AIS kedua koridor')                                       // tabel statistik lama tetap ada
            ->assertSee('src="'.asset('js/halaman/data-ais.js'), false);
    }

    public function test_tanpa_basis_data_memberi_pesan_jelas(): void
    {
        DB::purge('ais');
        config(['database.connections.ais.database' => $this->berkas.'.tidak-ada']);
        $this->getJson('/koridor/data-ais')->assertStatus(503)->assertJsonPath('tersedia', false);
        $this->get('/koridor')->assertOk()->assertSee('Basis data AIS belum disiapkan')->assertSee('Statistik lengkap data AIS kedua koridor');
    }
}
