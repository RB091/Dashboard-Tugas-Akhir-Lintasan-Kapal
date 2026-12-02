<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HalamanPublikTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_halaman_publik_tampil_dengan_angka_notebook(): void
    {
        // Sunda 10 menit, kapal bergerak: MDS-DTW unggul di 62,5% lintasan walau rata-rata FDA lebih kecil (uji DM p 0,5287).
        $this->get('/ringkasan')->assertOk()->assertSee('Ringkasan hasil kedua pendekatan')->assertSee('62,5%')->assertSee('Tidak signifikan')
            ->assertSee('88,9%')->assertSee('10 menit');
        $this->get('/koridor')->assertOk()->assertSee('2.373.385')->assertSee("06°20' Lintang Selatan");
        $this->get('/perbandingan/sunda')->assertOk()->assertSee('adam + 6 layer')->assertSee('0,3098')
            ->assertSee('Stride jendela latih')->assertSee('Lurus dan manuver')->assertSee('Lintasan uji bersama');
        $this->get('/perbandingan/madura')->assertOk()->assertSee('11,1%')->assertDontSee('Uji berpasangan belum tersedia');
        $this->get('/prediksi')->assertOk()->assertSee('Belum ada prediksi');
        $this->get('/perbandingan/tidak-ada')->assertNotFound();
    }

    public function test_beranda_pengantar_indikator_peta_dan_navigasi(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Analisis Pergerakan dan Prediksi Lintasan Kapal')
            // indikator utama dari data notebook
            ->assertSee('4,17')->assertSee('1.687')->assertSee('1.369')->assertSee('6.824')->assertSee('Horizon prediksi maksimum')
            // peta geografis interaktif dengan pilihan wilayah, lapisan, dan horizon
            ->assertSee('id="peta-beranda"', false)->assertSee('data-wilayah="sunda"', false)->assertSee('data-wilayah="madura"', false)
            ->assertSee('data-lapis="uji"', false)->assertSee('data-lapis="klaster"', false)->assertSee('data-horizon-peta', false)
            ->assertSee('vendor/leaflet/leaflet.js', false)
            // alur penelitian lima tahap dalam tab
            ->assertSee('role="tablist"', false)->assertSee('id="alur-5"', false)
            ->assertSee('Hermite Cubic Spline Interpolation')->assertSee('10 kelompok dengan Multidimensional Scaling berbasis Dynamic Time Warping', false)
            // hasil utama pada lintasan uji bersama
            ->assertSee('id="grafik-hasil-sunda"', false)->assertSee('0,310 km')->assertSee('0,268 km')->assertSee('62,5%')
            // navigasi ke kelima panel
            ->assertSee('href="'.route('beranda').'"', false)->assertSee('href="'.route('koridor').'"', false)
            ->assertSee('href="'.route('perbandingan').'"', false)->assertSee('href="'.route('prediksi.index').'"', false)
            ->assertSee('href="'.route('risiko').'"', false)
            ->assertSee('Masuk sebagai pengelola')
            ->assertSee('data-pil-nav', false)->assertSee('Dashboard Analisis')->assertSee('Data Automatic Identification System')
            ->assertDontSee('class="rel"', false);
    }

    public function test_beranda_terang_tanpa_foto_dan_istilah_lengkap(): void
    {
        $html = $this->get('/')->assertOk()
            ->assertDontSee('tema-laut', false)->assertDontSee('css/laut.css', false)->assertDontSee('hero-laut', false)
            ->assertSee('css/halaman/beranda.css', false)
            ->assertSee('Dua selat, dua aturan navigasi')->assertSee('145 kapal per hari')->assertSee('53.068 kapal per tahun')
            ->assertSee('4.843 Gross Tonnage')->assertSee('6.106 Gross Tonnage')
            ->getContent();
        // entitas HTML didekode dulu agar titik komanya tidak ikut terhitung
        $teks = html_entity_decode(strip_tags(preg_replace('#<(script|style|svg).*?</\1>#si', '', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        foreach (['—', ';', '|', '→', '·'] as $tanda) {
            $this->assertStringNotContainsString($tanda, $teks, "Tanda {$tanda} masih muncul di Beranda");
        }
        // istilah ilmiah ditulis lengkap; singkatan hanya boleh di dalam kurung setelah nama lengkapnya
        $tanpaKurung = preg_replace('/\([A-Z][A-Za-z-]*\)/', '', $teks);
        foreach (['AIS', 'ADE', 'DCPA', 'TCPA', 'MMSI', 'MDS-DTW', 'FDA-BFPCA', 'IDCMSA', 'MSIFE', 'TSS', 'GT'] as $singkatan) {
            $this->assertDoesNotMatchRegularExpression('/(?<![\w-])'.preg_quote($singkatan, '/').'(?![\w-])/', $tanpaKurung, "Singkatan {$singkatan} masih tampil di Beranda");
        }
    }

    public function test_tipografi_global_manrope_dan_source_sans_3(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('family=Manrope:wght@400..800&family=Source+Sans+3:wght@400..700&display=swap', $html);
        $berkas = ['css/app.css', 'css/halaman/beranda.css', 'js/inti.js', 'js/halaman/landing.js', 'js/halaman/risiko.js'];
        $kode = collect($berkas)->map(fn ($b) => file_get_contents(public_path($b)))->implode("\n")
            .collect(glob(resource_path('views/**/*.blade.php')) ?: [])->merge(glob(resource_path('views/*.blade.php')))
                ->map(fn ($b) => file_get_contents($b))->implode("\n");
        // font lama (condensed dan mono) serta font terlarang tidak boleh tertinggal di panel mana pun
        foreach (['Barlow', 'Golos', 'Spline Sans Mono', 'Inter', 'Roboto', 'Poppins', 'Plus Jakarta Sans', 'DM Sans', 'Space Grotesk', 'system-ui', '@font-face'] as $dilarang) {
            $this->assertDoesNotMatchRegularExpression('/(?<![\w-])'.preg_quote($dilarang, '/').'(?![\w-])/', $kode, "{$dilarang} tidak boleh dipakai.");
        }
        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString('--font-heading: "Manrope"', $css);
        $this->assertStringContainsString('--font-body: "Source Sans 3"', $css);
        $this->assertStringNotContainsString('font-stretch', $css);
        $this->assertStringNotContainsString('scaleX', $css);
        $this->assertStringNotContainsString('text-transform: uppercase', $css.file_get_contents(public_path('css/halaman/beranda.css')));
    }

    public function test_navigasi_atas_menandai_halaman_aktif(): void
    {
        foreach (['/' => 'Beranda', '/ringkasan' => 'Ringkasan', '/koridor' => 'Koridor', '/perbandingan/sunda' => 'Perbandingan metode', '/prediksi' => 'Prediksi', '/risiko-tabrakan' => 'Risiko Tabrakan'] as $jalur => $label) {
            $this->get($jalur)->assertOk()->assertSee('aria-current="page" >'.$label.'</a>', false);
        }
    }

    public function test_ringkasan_kpi_dan_detail_uji_statistik(): void
    {
        $this->get('/ringkasan')->assertOk()
            ->assertSee('data-tampil-koridor', false)->assertSee('Berdampingan')
            ->assertSee('0,268')->assertSee('0,310')->assertSee('0,231')           // ADE 10 menit FDA, MDS, acuan CV
            ->assertSee('Kesimpulan utama')->assertSee('694')
            ->assertSee('Uji Diebold-Mariano')->assertSee('0,6347')->assertSee('0,5287')     // sel dm_test Sunda
            ->assertSee('-3,8504')->assertSee('0,0013')                                      // sel dm_test Madura
            ->assertSee('Selisih galat signifikan secara statistik.')->assertSee('Selisih galat tidak signifikan secara statistik.')
            ->assertSee('Kesetaraan data uji')->assertSee('PERMANOVA')->assertSee('PERMDISP')
            ->assertSee('Kedua data uji setara pada pusat maupun keragaman sebarannya.')
            ->assertSee('0,5924')->assertSee('0,7894')->assertSee('0,8082')->assertSee('0,4772')   // p PERMANOVA/PERMDISP
            ->assertDontSee('Belum diuji')
            ->assertDontSee('Wilcoxon')
            ->assertSee('-0,147 sampai 0,040')
            ->assertSee('id="grafik-horizon-sunda"', false)->assertSee('id="grafik-horizon-madura"', false);
    }

    public function test_ringkasan_inferensi_dua_panel_dan_satu_akses_login(): void
    {
        $html = $this->get('/ringkasan')->assertOk()
            ->assertSee('Prediksi dengan model terlatih')
            ->assertSee('Model hasil notebook digunakan untuk memprediksi data Automatic Identification System baru tanpa pelatihan ulang.')
            ->assertSee('Model bawaan per koridor')->assertSee('Prediksi terbaru')
            ->assertSee('Belum ada prediksi')->assertSee('Jalankan prediksi untuk melihat hasil terbaru di sini.')
            ->assertSee('href="'.route('prediksi.index').'">Buka panel Prediksi</a>', false)
            ->getContent();
        // tautan login hanya sekali di area ini, kaki halaman Ringkasan tidak mengulangnya
        $this->assertSame(1, substr_count($html, '>Masuk sebagai pengelola</a>'));
        $this->get('/koridor')->assertSee('>Masuk sebagai pengelola</a>', false);       // panel lain tidak berubah
    }

    public function test_koridor_penjelajah_bertab_dengan_navstatus_dan_smi(): void
    {
        $this->get('/koridor')->assertOk()
            ->assertSee('role="tablist"', false)->assertSee('id="tab-kualitas"', false)->assertSee('Navigation Status')
            ->assertSee('2,37 juta')->assertSee('74,5%')->assertSee('1,80 juta')->assertSee('38,7%')
            ->assertSee('13,4%')->assertSee('5,8%')                                    // missing Navstatus/ROT/SMI
            ->assertSee('id="grafik-navstatus"', false)->assertSee('id="grafik-smi"', false)
            ->assertSee('2.234.795');                                                  // titik Kelas A Sunda yang mengirim Navstatus
    }

    public function test_perbandingan_pemilih_horizon_global_dan_rasio_menang(): void
    {
        $respons = $this->get('/perbandingan/sunda')->assertOk()
            ->assertSee('data-horizon data-nilai="1 menit"', false)->assertSee('data-horizon data-nilai="10 menit"', false)
            ->assertSee('id="grafik-sebaran"', false)->assertSee('Lintasan yang lebih akurat')
            ->assertSee('62,5%')->assertSee('Deret waktu atau fungsi kontinu');
        $this->assertSame(4, substr_count($respons->getContent(), 'data-h-blok="10 menit"'));
    }

    public function test_perbandingan_memakai_uji_diebold_mariano(): void
    {
        $this->get('/perbandingan/sunda')->assertOk()
            ->assertSee('Uji Diebold-Mariano')->assertSee('0,6347')->assertSee('0,5287')
            ->assertSee('Tidak signifikan')->assertSee('Harvey-Leybourne-Newbold')
            ->assertSee('Belum diuji')->assertSee('baru menjalankan')
            ->assertDontSee('Wilcoxon');
        $this->get('/perbandingan/madura')->assertOk()
            ->assertSee('-3,8504')->assertSee('0,0013')->assertSee('tanda-signifikan', false)
            ->assertDontSee('Wilcoxon');
        $this->get('/')->assertOk()->assertSee('0,5287')->assertSee('0,0013')->assertSee('uji Diebold-Mariano')->assertDontSee('Wilcoxon');
    }

    public function test_koridor_menampilkan_permanova_dan_permdisp(): void
    {
        $this->get('/koridor')->assertOk()
            ->assertSee('Kesetaraan data uji kedua pendekatan')->assertSee('Permutational Multivariate Analysis of Variance')->assertSee('Permutational Multivariate Analysis of Dispersion')
            ->assertSee('0,611')->assertSee('0,069')->assertSee('-3,051')->assertSee('-0,528')->assertSee('-6,665')
            ->assertSee('0,7683')->assertSee('0,1752')->assertSee('9.999')->assertSee('911')->assertSee('456')
            ->assertSee('jarak Dynamic Time Warping bukan jarak Euclidean.')
            ->assertDontSee('Hasil uji belum tersedia untuk koridor ini.')
            ->assertDontSee('Wilcoxon');

        // Setelah notebook mengekspor tabel_permanova, kartu memuat kesimpulan dan badge status.
        $akun = User::factory()->create();
        $ekspor = json_encode(['perbandingan' => ['sunda' => [
            'status' => 'belum tersedia',
            'uji_permanova' => ['status' => 'tersedia', 'n_permutasi' => 9999, 'jarak' => [
                ['jarak' => 'DTW ternormalisasi', 'n_mds_dtw' => 455, 'n_fda_bfpca' => 456,
                    'pseudo_F' => 4.5, 'p_permanova' => 0.002, 'F_permdisp' => 0.8, 'p_permdisp' => 0.41],
                ['jarak' => 'DTW mentah', 'n_mds_dtw' => 455, 'n_fda_bfpca' => 456,
                    'pseudo_F' => 2.1, 'p_permanova' => 0.03, 'F_permdisp' => 1.2, 'p_permdisp' => 0.2],
            ]],
        ]]]);
        $berkas = \Illuminate\Http\UploadedFile::fake()->createWithContent('hasil_notebook.json', $ekspor);
        $this->actingAs($akun)->post('/data', ['berkas' => $berkas])->assertSessionHasNoErrors();
        $this->get('/koridor')->assertOk()
            ->assertSee('Pusat sebaran kedua data uji berbeda, sedangkan keragamannya setara.')
            ->assertSee('Perbedaan terutama berasal dari pergeseran pusat, jadi selisih galat antarpendekatan perlu ditafsirkan hati-hati.')
            ->assertSee('4,500')->assertSee('0,0020')->assertSee('911')->assertSee('Dynamic Time Warping mentah');
    }

    public function test_panel_risiko_tabrakan_terintegrasi_di_dashboard(): void
    {
        $respons = $this->get('/risiko-tabrakan')->assertOk()
            ->assertSee('Risiko tabrakan kapal')->assertSee('data-pil-nav', false)              // header dan navigasi utama yang sama
            ->assertSee('href="'.route('risiko').'"', false)
            ->assertSee('data-risiko-koridor', false)->assertSee('data-risiko-metode', false)
            ->assertSee('id="peta-risiko"', false)->assertSee('vendor/leaflet/leaflet.js', false)->assertSee('id="grafik-jarak"', false)
            ->assertSee('id="risiko-putar"', false)->assertSee('id="risiko-waktu"', false)
            ->assertSee('Klasifikasi risiko dan ketepatan peringatan')->assertSee('Distance to Closest Point of Approach')
            // angka CPA lintasan uji bersama, keluaran sel jalankan_cpa notebook (Selat Sunda)
            ->assertSee('75,6')->assertSee('85,7')->assertSee('10,9')->assertSee('13,4');
        $html = $respons->getContent();
        $this->assertStringContainsString('"skenario"', $html);
        $this->assertNotEmpty(app(\App\Services\HasilNotebook::class)->ambil('perbandingan.sunda.skenario_cpa.skenario'), 'Skenario CPA Selat Sunda harus tersedia.');
        $this->get('/')->assertSee('href="'.route('risiko').'"', false);                  // menu baru ada di semua halaman
    }

    public function test_kanvas_prediksi_memuat_contoh_per_koridor(): void
    {
        $this->get('/prediksi')->assertOk()
            ->assertSee('id="peta-kanvas"', false)->assertSee('data-putar', false)->assertSee('id="laci-telemetri"', false)
            ->assertSee('Multidimensional Scaling berbasis Dynamic Time Warping')->assertSee('Kecepatan tetap')->assertSee('Belum ada prediksi')
            ->assertSee('Perubahan galat tiap menit');

        $json = $this->get('/prediksi/contoh/sunda')->assertOk()->json();
        $this->assertSame(['1 menit', '3 menit', '5 menit', '10 menit'], $json['horizon']);
        $jendela = $json['lintasan'][0]['jendela'][0];
        $this->assertCount(6, $jendela['konteks']);
        $this->assertCount(10, $jendela['asli']);
        $this->assertCount(3, $jendela['prediksi']['fda_bfpca']['3 menit']);
        $this->get('/prediksi/contoh/tidak-ada')->assertNotFound();
    }

    public function test_konteks_geografis_dan_regulasi_kedua_selat(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Lokasi kajian')
            ->assertSee('145')
            ->assertSee('26,1%')
            ->assertSee('Jalur terpisah formal (Traffic Separation Scheme)')
            ->assertSee('Perairan terbuka tanpa alur formal');

        $this->get('/koridor')->assertOk()
            ->assertSee('Geografi')
            ->assertSee('Lalu lintas')
            ->assertSee('Regulasi')
            ->assertSee('Tren armada 2020-2024')
            ->assertSee('132,92 juta Gross Tonnage')
            ->assertSee('6.106 Gross Tonnage')
            ->assertSee('Ashari dkk. (2024)');
    }

    public function test_narasi_halaman_publik_bebas_tanda_terlarang(): void
    {
        foreach (['/', '/ringkasan', '/koridor', '/perbandingan/sunda', '/perbandingan/madura', '/prediksi', '/risiko-tabrakan'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $teks = strip_tags(preg_replace('#<(script|style|svg).*?</>#si', '', $html));
            foreach (['—', '·', '–'] as $tanda) {
                $this->assertStringNotContainsString($tanda, $teks, "Tanda {$tanda} masih muncul di {$url}");
            }
        }
    }

    public function test_tamu_dialihkan_dari_halaman_pengelola(): void
    {
        foreach (['/model', '/prediksi/baru', '/data'] as $jalur) {
            $this->get($jalur)->assertRedirect('/masuk');
        }
        $this->post('/model')->assertRedirect('/masuk');
        $this->post('/prediksi')->assertRedirect('/masuk');
    }

    public function test_masuk_dan_keluar(): void
    {
        $akun = User::factory()->create(['email' => 'pengelola@contoh.test', 'password' => 'sandi-rahasia']);

        $this->post('/masuk', ['email' => $akun->email, 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/masuk', ['email' => $akun->email, 'password' => 'sandi-rahasia'])->assertRedirect(route('model.index'));
        $this->assertAuthenticatedAs($akun);

        $this->post('/keluar')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_header_keamanan_dan_csp_saat_debug_mati(): void
    {
        config(['app.debug' => false]);

        $respons = $this->get('/');

        $respons->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString("script-src 'self'", $respons->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline' https://fonts.googleapis.com", $respons->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("font-src 'self' https://fonts.gstatic.com", $respons->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('<script>', $respons->getContent(), 'Tidak boleh ada skrip inline.');
    }

    public function test_impor_data_notebook_menimpa_sebagian_dan_bisa_dikembalikan(): void
    {
        $akun = User::factory()->create();
        $ekspor = json_encode(['perbandingan' => ['sunda' => ['horizon' => ['10 menit' => ['strata' => ['bergerak' => ['fda_lebih_baik_persen' => 12.3]]]]]]]);
        $berkas = \Illuminate\Http\UploadedFile::fake()->createWithContent('hasil_notebook.json', $ekspor);

        $this->actingAs($akun)->post('/data', ['berkas' => $berkas])->assertSessionHasNoErrors();
        $this->get('/ringkasan')->assertSee('87,7%')->assertSee('88,9%');     // Sunda dari impor, Madura tetap bawaan
        $this->actingAs($akun)->get('/data')->assertOk()->assertSee('Uji berpasangan kedua pendekatan')->assertSee('4 horizon');

        $buruk = \Illuminate\Http\UploadedFile::fake()->createWithContent('x.json', json_encode(['asal' => 1]));
        $this->actingAs($akun)->post('/data', ['berkas' => $buruk])->assertSessionHasErrors('berkas');

        $this->actingAs($akun)->delete('/data')->assertSessionHasNoErrors();
        $this->get('/ringkasan')->assertSee('62,5%');
    }

    public function test_perbandingan_tanpa_uji_berpasangan_menampilkan_belum_tersedia(): void
    {
        $akun = User::factory()->create();
        $ekspor = json_encode(['perbandingan' => ['madura' => ['status' => 'belum tersedia', 'horizon' => []]]]);
        $berkas = \Illuminate\Http\UploadedFile::fake()->createWithContent('hasil_notebook.json', $ekspor);
        $this->actingAs($akun)->post('/data', ['berkas' => $berkas])->assertSessionHasNoErrors();

        $this->get('/perbandingan/madura')->assertOk()->assertSee('Uji berpasangan belum tersedia');
        $this->get('/perbandingan/sunda')->assertOk()->assertDontSee('Uji berpasangan belum tersedia');
    }
}
