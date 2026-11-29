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
        $this->get('/ringkasan')->assertOk()->assertSee('Hasil uji berpasangan')->assertSee('62,5%')->assertSee('Tidak signifikan')
            ->assertSee('88,9%')->assertSee('10 menit');
        $this->get('/koridor')->assertOk()->assertSee('2.373.385')->assertSee("06°20' LS");
        $this->get('/perbandingan/sunda')->assertOk()->assertSee('adam + 6 layer')->assertSee('0,3098')
            ->assertSee('Stride jendela latih')->assertSee('Lurus dan manuver')->assertSee('Lintasan uji bersama');
        $this->get('/perbandingan/madura')->assertOk()->assertSee('11,1%')->assertDontSee('Uji berpasangan belum tersedia');
        $this->get('/prediksi')->assertOk()->assertSee('Belum ada prediksi');
        $this->get('/perbandingan/tidak-ada')->assertNotFound();
    }

    public function test_beranda_peta_hero_alur_riset_dan_indeks(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Memetakan pergerakan kapal hingga')
            ->assertSee('id="peta-hero"', false)->assertSee('data-hero-koridor', false)->assertSee('id="hero-horizon"', false)
            ->assertSee('4,17 juta titik AIS mentah')
            ->assertSee('2,37 jt')->assertSee('1.687 kapal')->assertSee('1,80 jt')->assertSee('1.369 kapal')
            ->assertSee('10 vs 12')->assertSee('6 vs 5')                                   // klaster MDS vs FDA tiap koridor
            ->assertSee('0,268 / 0,310 km')
            ->assertSee('data-adegan="4"', false)
            ->assertSee('href="'.route('beranda').'"', false)->assertSee('href="'.route('koridor').'"', false)
            ->assertSee('href="'.route('perbandingan').'"', false)->assertSee('href="'.route('prediksi.index').'"', false)
            ->assertSee('Masuk sebagai pengelola')
            ->assertSee('data-pil-nav', false)->assertSee('Visualisasi Lintasan Kapal')->assertSee('Data AIS')->assertDontSee('AIS Agt 2026')
            ->assertDontSee('Kerangka IDCMSA-MSIFE, data AIS Agustus 2026')
            ->assertDontSee('class="rel"', false);                         // sidebar lama sudah tidak ada
    }

    public function test_beranda_tema_laut_dengan_kartu_perbandingan_dan_banner(): void
    {
        $html = $this->get('/')->assertOk()
            ->assertSee('class="tema-laut"', false)->assertSee('css/laut.css', false)
            ->assertSee('class="hero-ocean-svg"', false)->assertSee('class="hero-wave-divider"', false)
            ->assertSee('id="hero-ade-mds"', false)->assertSee('id="hero-ade-fda"', false)->assertSee('id="hero-ade"', false)
            ->assertSee('0,310')->assertSee('0,268')                                     // ADE 10 menit Sunda, kotak awal
            ->assertSee('Dua selat, dua aturan navigasi')->assertSee('145 kapal per hari')->assertSee('53.068 kapal per tahun')
            ->assertSee('4.843 GT')->assertSee('6.106 GT')->assertSee('Perairan dangkal dan semi tertutup.')
            ->assertSee('data-babak-ke="4"', false)->assertSee('1,57 jt')->assertSee('class="ikon-haluan"', false)
            ->assertSee('Telusuri hasil lengkap dua koridor')
            ->assertSee('Bandingkan karakteristik perairan, evaluasi uji statistik, dan simulasi lintasan kapal pada halaman dashboard.')
            ->getContent();
        // foto latar hero (Pexels) tersedia dalam WebP dan JPEG, besar dan kecil, dan dipakai laut.css
        foreach (['hero-laut.webp', 'hero-laut.jpg', 'hero-laut-kecil.webp', 'hero-laut-kecil.jpg'] as $berkas) {
            $this->assertFileExists(public_path('gambar/'.$berkas));
        }
        $this->assertStringContainsString('../gambar/hero-laut.webp', file_get_contents(public_path('css/laut.css')));
        // entitas HTML (&nbsp; dan sejenisnya) didekode dulu agar titik komanya tidak ikut terhitung
        $teks = html_entity_decode(strip_tags(preg_replace('#<(script|style|svg).*?</>#si', '', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        foreach (['—', ';', '|', '→', '·'] as $tanda) {
            $this->assertStringNotContainsString($tanda, $teks, "Tanda {$tanda} masih muncul di Beranda");
        }
    }

    public function test_tipografi_global_manrope_dan_source_sans_3(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('family=Manrope:wght@400..800&family=Source+Sans+3:wght@400..700&display=swap', $html);
        $berkas = ['css/app.css', 'css/laut.css', 'js/inti.js', 'js/halaman/landing.js', 'js/halaman/risiko.js'];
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
        $this->assertStringNotContainsString('text-transform: uppercase', $css.file_get_contents(public_path('css/laut.css')));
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
            ->assertSee('data-tampil-koridor', false)->assertSee('Side-by-Side')
            ->assertSee('0,268')->assertSee('0,310')->assertSee('0,231')           // ADE 10 menit FDA, MDS, acuan CV
            ->assertSee('Detail Uji Statistik')->assertSee('694')
            ->assertSee('Uji Diebold-Mariano')->assertSee('DM = 0,6347')->assertSee('p = 0,5287')     // sel dm_test Sunda
            ->assertSee('DM = -3,8504')->assertSee('p = 0,0013')                                  // sel dm_test Madura
            ->assertSee('MDS-DTW lebih akurat secara signifikan')->assertSee('Selisih galat tidak signifikan')
            ->assertSee('Kesetaraan data uji')->assertSee('PERMANOVA')->assertSee('PERMDISP')
            ->assertSee('Kedua data uji setara pada pusat maupun dispersi sebarannya.')
            ->assertSee('0,5924')->assertSee('0,7894')->assertSee('0,8082')->assertSee('0,4772')   // p PERMANOVA/PERMDISP
            ->assertDontSee('Belum diuji')
            ->assertDontSee('Wilcoxon')
            ->assertSee('-0,147 s.d. 0,040')
            ->assertSee('id="grafik-horizon"', false);
    }

    public function test_ringkasan_inferensi_dua_panel_dan_satu_akses_login(): void
    {
        $html = $this->get('/ringkasan')->assertOk()
            ->assertSee('Prediksi dengan model terlatih')
            ->assertSee('Model hasil notebook digunakan untuk memprediksi data AIS baru tanpa pelatihan ulang.')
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
            ->assertSee('role="tablist"', false)->assertSee('Navstatus &amp; SMI', false)
            ->assertSee('2,37 Jt')->assertSee('74,5%')->assertSee('1,80 Jt')->assertSee('38,7%')
            ->assertSee('13,4%')->assertSee('5,8%')                                    // missing Navstatus/ROT/SMI
            ->assertSee('id="grafik-navstatus"', false)->assertSee('id="grafik-smi"', false)
            ->assertSee('2.234.795');                                                  // titik Kelas A Sunda yang mengirim Navstatus
    }

    public function test_perbandingan_pemilih_horizon_global_dan_rasio_menang(): void
    {
        $respons = $this->get('/perbandingan/sunda')->assertOk()
            ->assertSee('data-horizon data-nilai="1 menit"', false)->assertSee('data-horizon data-nilai="10 menit"', false)
            ->assertSee('id="grafik-sebaran"', false)->assertSee('Rasio menang/kalah')
            ->assertSee('62,5%')->assertSee('Deret waktu atau fungsi kontinu');
        $this->assertSame(4, substr_count($respons->getContent(), 'data-h-blok="10 menit"'));
    }

    public function test_perbandingan_memakai_uji_diebold_mariano(): void
    {
        $this->get('/perbandingan/sunda')->assertOk()
            ->assertSee('Uji Diebold-Mariano')->assertSee('0,6347')->assertSee('0,5287')
            ->assertSee('Tidak signifikan')->assertSee('koreksi Harvey-Leybourne-Newbold (HLN)')
            ->assertSee('Belum diuji')->assertSee('Notebook baru menjalankan uji DM untuk horizon 10 menit.')
            ->assertDontSee('Wilcoxon');
        $this->get('/perbandingan/madura')->assertOk()
            ->assertSee('-3,8504')->assertSee('0,0013')->assertSee('tanda-signifikan', false)
            ->assertDontSee('Wilcoxon');
        $this->get('/')->assertOk()->assertSee('uji DM p 0,5287')->assertSee('uji DM p 0,0013')->assertDontSee('Wilcoxon');
    }

    public function test_koridor_menampilkan_permanova_dan_permdisp(): void
    {
        $this->get('/koridor')->assertOk()
            ->assertSee('Verifikasi distribusi data uji')->assertSee('PERMANOVA')->assertSee('PERMDISP')
            ->assertSee('0,611')->assertSee('0,069')->assertSee('-3,051')->assertSee('-0,528')->assertSee('-6,665')
            ->assertSee('0,7683')->assertSee('0,1752')->assertSee('9.999')->assertSee('911')->assertSee('456')
            ->assertSee('Nilai pseudo-F negatif muncul karena jarak DTW bukan jarak Euclidean.')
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
            ->assertSee('Pusat sebaran kedua data uji berbeda, sedangkan dispersinya setara.')
            ->assertSee('Perbedaan terutama berasal dari pergeseran pusat.')
            ->assertSee('4,500')->assertSee('0,0020')->assertSee('911')->assertSee('DTW mentah');
    }

    public function test_panel_risiko_tabrakan_terintegrasi_di_dashboard(): void
    {
        $respons = $this->get('/risiko-tabrakan')->assertOk()
            ->assertSee('Risiko tabrakan kapal')->assertSee('data-pil-nav', false)              // header dan navigasi utama yang sama
            ->assertSee('href="'.route('risiko').'"', false)
            ->assertSee('data-risiko-koridor', false)->assertSee('data-risiko-metode', false)
            ->assertSee('id="adegan-cpa"', false)->assertSee('id="ikon-kapal"', false)->assertSee('id="grafik-jarak"', false)
            ->assertSee('id="risiko-putar"', false)->assertSee('id="risiko-waktu"', false)
            ->assertSee('Tingkat risiko dan ketepatan peringatan')->assertSee('MDS-DTW dan FDA-BFPCA dalam kerangka IDCMSA-MSIFE')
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
            ->assertSee('Prediksi MDS-DTW')->assertSee('Kecepatan tetap')->assertSee('Belum ada prediksi');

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
            ->assertSee('Jalur terpisah formal (TSS)')
            ->assertSee('Perairan terbuka tanpa alur formal');

        $this->get('/koridor')->assertOk()
            ->assertSee('Geografi')
            ->assertSee('Lalu lintas')
            ->assertSee('Regulasi')
            ->assertSee('Tren armada 2020-2024')
            ->assertSee('132,92 juta GT')
            ->assertSee('6.106 GT')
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
