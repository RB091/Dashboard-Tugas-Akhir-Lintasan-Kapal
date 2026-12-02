<?php

namespace Tests\Feature;

use App\Models\ModelTerlatih;
use App\Models\Prediksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Alur model dan prediksi dengan layanan Python dipalsukan (Http::fake),
 * sehingga uji ini berjalan tanpa PyTorch.
 */
class ModelDanPrediksiTest extends TestCase
{
    use RefreshDatabase;

    private User $akun;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['msife.layanan.url' => 'http://layanan.uji', 'msife.layanan.token' => 'token-uji']);
        $this->akun = User::factory()->create();
    }

    private function metadata(int $klaster = 2, int $nLangkah = 10): array
    {
        return [
            'format' => 'msife_langsung',
            'jumlah_klaster' => $klaster,
            'n_langkah' => $nLangkah, 'horizon_menit' => (float) $nLangkah, 'interval_s' => 60.0,
            'fitur' => ['Longitude', 'Latitude', 'cog_sin', 'cog_cos', 'SOG'],
            'seragam' => ['panjang_sekuens' => 6, 'n_langkah' => $nLangkah, 'horizon_menit' => (float) $nLangkah, 'interval_s' => 60,
                'langkah_jendela' => 3, 'n_layer' => 6, 'hidden_size' => 8, 'n_head' => 4, 'd_model' => 24, 'optimizer' => 'adam', 'lr' => 0.001],
            'klaster' => array_map(fn ($i) => ['id' => $i, 'epoch' => 50, 'riwayat_loss' => [0.5, 0.2], 'skor_validasi_km' => 0.1,
                'n_parameter' => 100, 'rentang_lon' => [105.5, 106.0], 'rentang_lat' => [-6.3, -5.8]], range(1, $klaster)),
        ];
    }

    private function hasilPalsu(): array
    {
        $titik = fn (int $n) => array_map(fn ($i) => [105.8 + $i * 0.001, -5.9], range(1, $n));
        $jendela = ['i' => 0, 'waktu' => '2026-08-01T00:06:00Z', 'konteks' => $titik(6), 'asli' => $titik(10),
            'prediksi' => ['mds_dtw' => $titik(10), 'cv' => $titik(10), 'diam' => $titik(10)],
            'galat_km' => ['mds_dtw' => array_fill(0, 10, 0.1), 'cv' => array_fill(0, 10, 0.01), 'diam' => array_fill(0, 10, 0.2)],
            'pindah_m' => 900.0, 'bergerak' => true];

        return [
            'versi' => 2,
            'kerangka' => ['panjang_sekuens' => 6, 'interval_s' => 60, 'n_langkah' => 10, 'langkah_jendela' => 10, 'horizon_s' => 600,
                'horizon_menit' => 10, 'ambang_gerak_m_per_menit' => 50, 'ambang_gerak_m' => 500, 'interpolasi' => 'otomatis', 'prediksi' => 'langsung'],
            'ringkas' => ['n_lintasan' => 1, 'n_jendela' => 1, 'n_bergerak' => 1, 'berpasangan' => null,
                'metrik' => ['semua' => ['mds_dtw' => ['ADE_km' => 0.1234, 'FDE_km' => 0.2, 'MDE_km' => 0.2, 'n' => 1], 'cv' => ['ADE_km' => 0.01]],
                    'bergerak' => ['mds_dtw' => ['ADE_km' => 0.1234, 'FDE_km' => 0.2, 'MDE_km' => 0.2468, 'n' => 1]]],
                'kurva' => ['menit' => range(1, 10), 'detik' => range(60, 600, 60), 'semua' => ['mds_dtw' => array_fill(0, 10, 0.1)]],
                'ci95_ADE_bergerak' => ['mds_dtw' => [0.1111, 0.1357], 'cv' => [0.005, 0.02]],
                'ci95_selisih_cv' => ['mds_dtw' => [0.09, 0.12]],
                'haluan' => ['lurus_deg' => 5, 'manuver_deg' => 30, 'jumlah' => ['lurus' => 0, 'manuver' => 1, 'antara' => 0],
                    'metrik' => ['lurus' => ['mds_dtw' => ['ADE_km' => null], 'cv' => ['ADE_km' => null]],
                        'manuver' => ['mds_dtw' => ['ADE_km' => 0.4321, 'FDE_km' => 0.5, 'MDE_km' => 0.5], 'cv' => ['ADE_km' => 0.6]]],
                    'unggul_dari_cv_persen' => ['lurus' => ['mds_dtw' => null], 'manuver' => ['mds_dtw' => 100.0]]],
                'pengaruh' => ['n_ulang' => 3, 'model' => ['mds_dtw' => ['dasar' => ['ADE_semua_km' => 0.1234, 'ADE_bergerak_km' => 0.1234],
                    'grup' => [['grup' => 'kinematik: COG', 'naik_ADE_semua_km' => 0.0567, 'naik_ADE_semua_km_sd' => 0.001,
                        'naik_ADE_bergerak_km' => 0.0567, 'naik_ADE_bergerak_km_sd' => 0.001, 'naik_ADE_bergerak_persen' => 45.9]]]]]],
            'lintasan' => [['id' => 'kapal_1', 'n_titik' => 12, 'n_jendela' => 1, 'n_bergerak' => 1, 'jalur' => $titik(12),
                'klaster' => ['mds_dtw' => ['id' => 1, 'cara' => 'kolom']], 'metrik' => ['semua' => ['mds_dtw' => 0.1234]],
                'jendela' => [$jendela], 'prakiraan' => null]],
            'peringatan' => ['Contoh peringatan.'],
            'durasi_detik' => 0.12,
        ];
    }

    public function test_unggah_model_diperiksa_layanan_lalu_menjadi_bawaan(): void
    {
        Http::fake(['layanan.uji/model/periksa' => Http::response($this->metadata(13))]);

        $respons = $this->actingAs($this->akun)->post('/model', [
            'berkas' => UploadedFile::fake()->create('msife_sunda_adam_plus_6_layer.pt', 64),
            'koridor' => 'sunda', 'metode' => 'mds_dtw', 'nama' => 'adam + 6 layer',
        ]);

        $model = ModelTerlatih::sole();
        $respons->assertRedirect(route('model.show', $model));
        $this->assertSame(13, $model->jumlah_klaster);
        $this->assertTrue($model->aktif);
        Storage::disk('local')->assertExists($model->berkas);
        $this->assertStringStartsWith('model/sunda_mds_dtw_', $model->berkas);

        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Token', 'token-uji') && $r['path'] === $model->berkas);
        $this->actingAs($this->akun)->get(route('model.show', $model))->assertOk()->assertSee('adam + 6 layer');
        $this->actingAs($this->akun)->get('/model')->assertOk()->assertSee('adam + 6 layer');
    }

    public function test_model_ditolak_layanan_tidak_disimpan(): void
    {
        Http::fake(['layanan.uji/model/periksa' => Http::response(['detail' => 'Berkas memuat objek di luar daftar aman.'], 422)]);

        $this->actingAs($this->akun)->post('/model', [
            'berkas' => UploadedFile::fake()->create('jahat.pt', 4), 'koridor' => 'sunda', 'metode' => 'mds_dtw',
        ])->assertSessionHasErrors(['berkas' => 'Berkas memuat objek di luar daftar aman.']);

        $this->assertSame(0, ModelTerlatih::count());
        $this->assertSame([], Storage::disk('local')->files('model'));
    }

    public function test_ekstensi_selain_pt_ditolak_sebelum_menyentuh_layanan(): void
    {
        Http::fake();

        $this->actingAs($this->akun)->post('/model', [
            'berkas' => UploadedFile::fake()->create('model.h5', 4), 'koridor' => 'sunda', 'metode' => 'mds_dtw',
        ])->assertSessionHasErrors('berkas');

        Http::assertNothingSent();
    }

    public function test_layanan_mati_memberi_pesan_yang_jelas(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection refused'));

        $this->actingAs($this->akun)->post('/model', [
            'berkas' => UploadedFile::fake()->create('a.pt', 4), 'koridor' => 'madura', 'metode' => 'fda_bfpca',
        ])->assertSessionHasErrors('berkas');

        $this->assertStringContainsString('tidak bisa dihubungi', session('errors')->first('berkas'));
        $this->actingAs($this->akun)->get('/model')->assertOk()->assertSee('Layanan inferensi belum berjalan');
    }

    public function test_daftarkan_berkas_dari_storage_dan_ganti_model_bawaan(): void
    {
        Http::fake(['layanan.uji/model/periksa' => Http::response($this->metadata()), 'layanan.uji/*' => Http::response(['status' => 'ok', 'ada' => true])]);
        Storage::disk('local')->put('model/dari_scp.pt', 'isi');
        Storage::disk('local')->put('model/dari_scp_2.pt', 'isi lain');

        $this->actingAs($this->akun)->get('/model')->assertSee('dari_scp.pt');
        $this->actingAs($this->akun)->post('/model/daftarkan', ['berkas' => 'model/dari_scp.pt', 'koridor' => 'madura', 'metode' => 'fda_bfpca'])->assertSessionHasNoErrors();
        $this->actingAs($this->akun)->post('/model/daftarkan', ['berkas' => 'model/dari_scp_2.pt', 'koridor' => 'madura', 'metode' => 'fda_bfpca'])->assertSessionHasNoErrors();
        $this->actingAs($this->akun)->post('/model/daftarkan', ['berkas' => '../.env', 'koridor' => 'madura', 'metode' => 'fda_bfpca'])->assertSessionHasErrors('daftarkan');

        [$pertama, $kedua] = ModelTerlatih::orderBy('id')->get();
        $this->assertTrue($pertama->aktif);
        $this->assertFalse($kedua->aktif);

        $this->actingAs($this->akun)->post(route('model.aktifkan', $kedua));
        $this->assertFalse($pertama->fresh()->aktif);
        $this->assertTrue($kedua->fresh()->aktif);

        $this->actingAs($this->akun)->delete(route('model.destroy', $kedua));
        Storage::disk('local')->assertMissing('model/dari_scp_2.pt');
        $this->assertTrue($pertama->fresh()->aktif, 'Model tersisa naik menjadi bawaan.');
    }

    public function test_prediksi_mengirim_path_ke_layanan_dan_menyimpan_hasil(): void
    {
        Http::fake(['layanan.uji/prediksi' => Http::response($this->hasilPalsu()), 'layanan.uji/health' => Http::response(['status' => 'ok', 'torch' => '2.x'])]);
        Storage::disk('local')->put('model/a.pt', 'x');
        $model = ModelTerlatih::create(['nama' => 'adam + 6 layer', 'koridor' => 'sunda', 'metode' => 'mds_dtw', 'berkas' => 'model/a.pt',
            'nama_asli' => 'a.pt', 'ukuran' => 1, 'sha256' => str_repeat('a', 64), 'jumlah_klaster' => 2, 'metadata' => $this->metadata(), 'aktif' => true]);

        $this->actingAs($this->akun)->get('/prediksi/baru')->assertOk()->assertSee('adam + 6 layer');

        $respons = $this->actingAs($this->akun)->post('/prediksi', [
            'koridor' => 'sunda', 'model' => ['mds_dtw' => $model->id, 'fda_bfpca' => ''], 'klaster' => ['mds_dtw' => '3'],
            'sumber' => 'unggah', 'berkas' => UploadedFile::fake()->createWithContent('Lintasan Uji Sunda.csv', "TimeStamp,Longitude,Latitude\n"),
            'langkah' => '', 'interpolasi' => 'otomatis', 'ambang_gerak_m_per_menit' => 50, 'prakiraan_ujung' => '1',
        ]);

        $prediksi = Prediksi::sole();
        $respons->assertRedirect(route('prediksi.show', $prediksi));
        $this->assertSame('Lintasan Uji Sunda', $prediksi->judul);
        $this->assertSame(0.1234, $prediksi->ade('mds_dtw'));
        Storage::disk('local')->assertExists($prediksi->berkas_hasil);
        Storage::disk('local')->assertExists($prediksi->berkas_masukan);

        Http::assertSent(function (Request $r) use ($prediksi) {
            return str_ends_with($r->url(), '/prediksi')
                && $r['data'] === $prediksi->berkas_masukan
                && $r['daftar_model'][0] === ['kunci' => 'mds_dtw', 'label' => config('msife.metode.mds_dtw.nama'), 'path' => 'model/a.pt', 'kolom_klaster' => 'cluster_mds', 'klaster_tetap' => 3]
                && $r['opsi']['langkah'] === null && $r['opsi']['ambang_gerak_m_per_menit'] === 50.0
                && $r['opsi']['prakiraan_ujung'] === true && $r['opsi']['analisis_pengaruh'] === false
                && $r['opsi']['n_bootstrap'] === 2000 && $r['opsi']['n_ulang_pengaruh'] === 3
                && ! array_key_exists('n_langkah', $r['opsi']) && ! array_key_exists('pakai_eksogen', $r['opsi']);
        });
        $this->assertSame(10, $prediksi->opsi['langkah'], 'Langkah jendela diisi dari kerangka hasil layanan.');
        $this->assertEquals(10.0, $prediksi->model[0]['horizon_menit']);
        $this->assertSame([0.1111, 0.1357], data_get($prediksi->ringkas, 'ci95_ADE_bergerak.mds_dtw'));

        // halaman hasil dan datanya terbuka untuk tamu; menghapus hanya untuk pengelola
        auth()->logout();
        $this->get(route('prediksi.show', $prediksi))->assertOk()->assertSee('0,1234')->assertDontSee('Hapus')
            ->assertSee('10 menit ke depan')->assertSee('0,1111 s.d. 0,1357')->assertSee('0,2468')
            ->assertSee('Galat menurut kondisi haluan')->assertSee('0,4321')
            ->assertSee('Pengaruh grup fitur')->assertSee('kinematik: COG')->assertSee('45,9%');
        $this->get(route('prediksi.data', $prediksi))->assertOk()->assertJsonPath('lintasan.0.id', 'kapal_1');
        $this->get('/prediksi')->assertOk()->assertSee('Lintasan Uji Sunda');
        $this->delete(route('prediksi.destroy', $prediksi))->assertRedirect('/masuk');

        $this->actingAs($this->akun)->delete(route('prediksi.destroy', $prediksi))->assertRedirect(route('prediksi.index'));
        Storage::disk('local')->assertMissing($prediksi->berkas_hasil);
        Storage::disk('local')->assertMissing($prediksi->berkas_masukan);
    }

    public function test_prediksi_menolak_model_dari_koridor_lain_dan_galat_layanan_tidak_meninggalkan_berkas(): void
    {
        $madura = ModelTerlatih::create(['nama' => 'm', 'koridor' => 'madura', 'metode' => 'mds_dtw', 'berkas' => 'model/m.pt',
            'nama_asli' => 'm.pt', 'ukuran' => 1, 'sha256' => str_repeat('b', 64)]);
        $isian = fn (array $ubah = []) => array_merge([
            'koridor' => 'sunda', 'model' => ['mds_dtw' => $madura->id], 'sumber' => 'unggah',
            'berkas' => UploadedFile::fake()->createWithContent('data.csv', "a,b\n1,2\n"),
            'langkah' => '', 'interpolasi' => 'otomatis', 'ambang_gerak_m_per_menit' => 50,
        ], $ubah);

        $this->actingAs($this->akun)->post('/prediksi', $isian())->assertSessionHasErrors('model.mds_dtw');
        $this->actingAs($this->akun)->post('/prediksi', $isian(['model' => ['mds_dtw' => '']]))->assertSessionHasErrors('model');

        Http::fake(['layanan.uji/prediksi' => Http::response(['detail' => "Kolom wajib tidak ada: ['TimeStamp']"], 422)]);
        $this->actingAs($this->akun)->post('/prediksi', $isian(['koridor' => 'madura']))
            ->assertSessionHasErrors(['layanan' => "Kolom wajib tidak ada: ['TimeStamp']"]);

        $this->assertSame(0, Prediksi::count());
        $this->assertSame([], Storage::disk('local')->files('masukan'));
    }

    public function test_prediksi_menolak_dua_model_dengan_horizon_berbeda(): void
    {
        Http::fake();
        $buat = fn (string $metode, int $n) => ModelTerlatih::create(['nama' => "msife {$n} menit", 'koridor' => 'sunda', 'metode' => $metode,
            'berkas' => "model/{$metode}_{$n}.pt", 'nama_asli' => 'x.pt', 'ukuran' => 1, 'sha256' => str_repeat('c', 64),
            'jumlah_klaster' => 2, 'metadata' => $this->metadata(2, $n)]);
        $mds = $buat('mds_dtw', 10);
        $fda = $buat('fda_bfpca', 5);
        $this->assertSame('10 menit', $mds->labelHorizon());
        $this->assertSame(5, $fda->nLangkah());

        $this->actingAs($this->akun)->post('/prediksi', [
            'koridor' => 'sunda', 'model' => ['mds_dtw' => $mds->id, 'fda_bfpca' => $fda->id], 'sumber' => 'unggah',
            'berkas' => UploadedFile::fake()->createWithContent('data.csv', "a,b\n1,2\n"),
            'interpolasi' => 'otomatis', 'ambang_gerak_m_per_menit' => 50,
        ])->assertSessionHasErrors(['model' => 'Kedua model harus ber-horizon sama; yang dipilih: 10 menit dan 5 menit.']);

        Http::assertNothingSent();
        $this->actingAs($this->akun)->get('/prediksi/baru')->assertOk()->assertSee('data-horizon="5"', false)->assertSee('10 menit');
    }
}
