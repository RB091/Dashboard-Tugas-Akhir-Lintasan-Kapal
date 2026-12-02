@extends('tata-letak.utama')

@section('judul', 'Ringkasan')
@section('kaki_tanpa_masuk', '1')

@php
    use App\Support\Angka;
    use App\Support\UjiStatistik;

    $metode = config('msife.metode');
    $nama = fn ($m) => $metode[$m]['nama'] ?? $m;
    $kerangka = $meta['kerangka'] ?? [];
    $periode = $meta['periode'] ?? [];
    $adaPasangan = collect($ringkasan)->contains(fn ($r) => filled(data_get($r, 'pasangan.strata.bergerak')));
    $adaHorizon = collect($ringkasan)->contains(fn ($r) => collect($r['uji_horizon'])->contains(fn ($u) => filled($u)));
    $rentang = fn ($ci, $d = 3) => is_array($ci) && count($ci) === 2 ? Angka::desimal($ci[0], $d).' sampai '.Angka::desimal($ci[1], $d) : Angka::KOSONG;
    $kunciAwal = array_key_first($ringkasan);
    $daftarHorizon = collect($kerangka['horizon_menit'] ?? config('msife.horizon_menit'))->map(fn ($m) => Angka::bulat($m))->implode(', ');
    // sel tabel per koridor: disembunyikan saat hanya satu koridor dipilih
    $sel = fn ($kunci) => 'data-koridor-sel="'.$kunci.'"'.($kunci !== $kunciAwal ? ' hidden' : '');
@endphp

@section('isi')
    <header class="kepala-baris kepala-panel">
        <div class="kepala-halaman">
            <p class="kicker">Ringkasan hasil penelitian, horizon {{ $utama }}</p>
            <h1>Ringkasan hasil kedua pendekatan</h1>
            <p>
                Model Multi-Source Information Fusion Enhanced Network (MSIFE) memprediksi posisi kapal hingga {{ $utama }} ke depan.
                Sebelum dimodelkan, lintasan kapal dikelompokkan dengan dua pendekatan berikut. Halaman ini merangkum akurasi,
                uji statistik, dan kesimpulan keduanya.
            </p>
            <ul class="legenda-metode" aria-label="Pendekatan yang dibandingkan">
                @foreach ($metode as $km => $m)
                    <li><span class="kunci w-{{ $km }}">{{ $m['nama'] }} ({{ $m['singkatan'] }})</span></li>
                @endforeach
            </ul>
        </div>
        <div class="sakelar" role="group" aria-label="Koridor yang ditampilkan">
            @foreach ($ringkasan as $kunci => $r)
                <button type="button" data-tampil-koridor data-nilai="{{ $kunci }}" aria-pressed="{{ $kunci === $kunciAwal ? 'true' : 'false' }}">{{ $r['nama'] }}</button>
            @endforeach
            <button type="button" data-tampil-koridor data-nilai="dua" aria-pressed="false">Berdampingan</button>
        </div>
    </header>

    <nav class="navigasi-bagian" aria-label="Bagian halaman Ringkasan">
        <a href="#judul-kpi">Indikator utama</a>
        <a href="#judul-karakteristik">Karakteristik data</a>
        <a href="#judul-horizon">Galat per horizon</a>
        <a href="#judul-banding">Perbandingan pendekatan</a>
        <a href="#judul-uji">Uji statistik</a>
        <a href="#judul-kesimpulan">Kesimpulan</a>
        <a href="#judul-prediksi">Model terlatih</a>
    </nav>

    {{-- ================================================================ 1. indikator utama --}}
    <section class="bagian bagian-awal" aria-labelledby="judul-kpi">
        <h2 id="judul-kpi">Indikator utama pada horizon {{ $utama }}</h2>
        <p>
            Average Displacement Error (ADE) adalah rata-rata jarak antara posisi prediksi dan posisi sebenarnya sepanjang horizon.
            Nilainya dihitung saat kapal bergerak, pada lintasan uji yang sama untuk kedua pendekatan.
        </p>
        @if ($adaPasangan)
            @foreach ($ringkasan as $kunci => $r)
                @php
                    $b = data_get($r, 'pasangan.strata.bergerak');
                    $cv = data_get($r, 'uji.fda_bfpca.metrik.bergerak.cv.ADE_km');
                    $fdaPersen = data_get($b, 'fda_lebih_baik_persen');
                    $fdaUnggul = is_numeric($fdaPersen) && $fdaPersen > 50;
                @endphp
                <div class="kpi-blok" data-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif>
                    <p class="kpi-koridor"><span class="kunci w-{{ $kunci }}">{{ $r['nama'] }}</span></p>
                    @if ($b)
                        <div class="kpi-deret">
                            @foreach (['fda_bfpca' => $b['ADE_fda'], 'mds_dtw' => $b['ADE_mds']] as $km => $nilai)
                                <div class="kpi">
                                    <p class="kpi-label"><span class="kunci w-{{ $km }} kunci-bungkus">{{ $nama($km) }}</span></p>
                                    <p class="kpi-angka">{{ Angka::desimal($nilai, 3) }}<small>km</small></p>
                                    <p class="kpi-ket">Average Displacement Error pada {{ Angka::bulat($b['n_lintasan']) }} lintasan uji bersama</p>
                                </div>
                            @endforeach
                            <div class="kpi">
                                <p class="kpi-label">Lintasan dengan galat lebih kecil
                                    <x-info label="Tentang keunggulan per lintasan">Persentase lintasan uji yang galatnya lebih kecil untuk pendekatan ini. Arahnya bisa berbeda dengan rata-rata karena segelintir lintasan bergalat besar ikut menggeser rata-rata.</x-info></p>
                                <p class="kpi-angka">{{ Angka::persen($fdaUnggul ? $fdaPersen : 100 - $fdaPersen, 1) }}</p>
                                <p class="kpi-ket">dicapai {{ $nama($fdaUnggul ? 'fda_bfpca' : 'mds_dtw') }}</p>
                            </div>
                            <div class="kpi">
                                <p class="kpi-label"><span class="kunci w-cv">Acuan kecepatan tetap</span>
                                    <x-info label="Tentang acuan kecepatan tetap">Prediksi pembanding tanpa model yang meneruskan kecepatan dan arah terakhir kapal. Nilainya dihitung pada jendela uji Functional Data Analysis dengan Bivariate Functional Principal Component Analysis. Acuan ini sulit dikalahkan saat kapal melaju lurus, tetapi gagal saat kapal bermanuver.</x-info></p>
                                <p class="kpi-angka">{{ Angka::desimal($cv, 3) }}<small>km</small></p>
                                <p class="kpi-ket">Average Displacement Error tanpa model, sebagai pembanding</p>
                            </div>
                        </div>
                    @else
                        <p>Uji berpasangan {{ $utama }} belum tersedia untuk koridor ini.</p>
                    @endif
                </div>
            @endforeach
        @else
            <div class="kosong">
                <h3>Belum ada hasil uji berpasangan</h3>
                <p>Jalankan sel ekspor di notebook, lalu impor berkasnya di halaman Data notebook.</p>
            </div>
        @endif
    </section>

    {{-- ================================================================ 2. karakteristik data --}}
    <section class="bagian" aria-labelledby="judul-karakteristik">
        <p class="kicker">Data penelitian</p>
        <h2 id="judul-karakteristik">Ringkasan karakteristik data</h2>
        <p>
            @if (! empty($periode['mulai']) && ! empty($periode['selesai']))
                Kedua koridor diamati pada periode yang sama,
                {{ \Illuminate\Support\Carbon::parse($periode['mulai'])->translatedFormat('j F Y') }} sampai
                {{ \Illuminate\Support\Carbon::parse($periode['selesai'])->translatedFormat('j F Y') }}.
            @endif
            Selat Sunda adalah jalur pelayaran internasional Alur Laut Kepulauan Indonesia I, sedangkan Selat Madura menjadi gerbang Pelabuhan Tanjung Perak.
        </p>
        <div class="panel">
            <div class="gulir">
                <table class="tabel tabel-koridor">
                    <thead>
                    <tr>
                        <th scope="col">Ukuran</th>
                        @foreach ($ringkasan as $kunci => $r)
                            <th scope="col" class="angka" {!! $sel($kunci) !!}><span class="kunci w-{{ $kunci }}">{{ $r['nama'] }}</span></th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    <tr>
                        <th scope="row">Titik Automatic Identification System di dalam batas koridor</th>
                        @foreach ($ringkasan as $kunci => $r)<td class="angka" {!! $sel($kunci) !!}>@angka(data_get($r, 'mentah.titik'))</td>@endforeach
                    </tr>
                    <tr>
                        <th scope="row">Kapal unik menurut Maritime Mobile Service Identity</th>
                        @foreach ($ringkasan as $kunci => $r)<td class="angka" {!! $sel($kunci) !!}>@angka(data_get($r, 'mentah.mmsi'))</td>@endforeach
                    </tr>
                    <tr>
                        <th scope="row">Lintasan untuk pemodelan</th>
                        @foreach ($ringkasan as $kunci => $r)<td class="angka" {!! $sel($kunci) !!}>@angka(data_get($r, 'lintasan.untuk_model'))</td>@endforeach
                    </tr>
                    <tr>
                        <th scope="row">Titik setelah interpolasi {{ Angka::bulat(data_get($ringkasan[$kunciAwal], 'lintasan.interval_s', 60) / 60) }} menit</th>
                        @foreach ($ringkasan as $kunci => $r)<td class="angka" {!! $sel($kunci) !!}>@angka(data_get($r, 'lintasan.titik_interpolasi'))</td>@endforeach
                    </tr>
                    @foreach ($metode as $km => $m)
                        <tr>
                            <th scope="row">Kelompok lintasan, <span class="kunci w-{{ $km }} kunci-bungkus">{{ $m['nama'] }}</span></th>
                            @foreach ($ringkasan as $kunci => $r)<td class="angka" {!! $sel($kunci) !!}>@angka(data_get($r, "embedding.{$km}.n_klaster") ?? data_get($r, "embedding.{$km}.akhir.n_klaster"))</td>@endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <p class="panel-kaki"><a href="{{ route('koridor') }}" class="panah">Lihat peta dan karakteristik lengkap tiap koridor</a></p>
    </section>

    {{-- ================================================================ 3. galat menurut horizon --}}
    @if ($adaHorizon)
        <section class="bagian" aria-labelledby="judul-horizon">
            <p class="kicker">Perubahan galat</p>
            <h2 id="judul-horizon">Galat menurut horizon prediksi
                <x-info label="Cara membaca grafik">Average Displacement Error kapal bergerak pada data uji tiap pendekatan untuk horizon {{ $daftarHorizon }} menit. Kedua grafik memakai skala sumbu yang sama agar bisa dibandingkan langsung.</x-info></h2>
            <p>Galat bertambah hampir sebanding dengan panjang horizon. Galat yang tidak melonjak pada horizon panjang menandakan model cukup stabil.</p>
            <ul class="legenda legenda-grafik" aria-label="Keterangan garis grafik">
                <li><span class="kunci kunci-putus w-mds_dtw">{{ $nama('mds_dtw') }}</span></li>
                <li><span class="kunci kunci-titik w-fda_bfpca">{{ $nama('fda_bfpca') }}</span></li>
                <li><span class="kunci kunci-garis w-cv">Acuan kecepatan tetap</span></li>
            </ul>
            <div class="kisi-koridor">
                @foreach ($ringkasan as $kunci => $r)
                    <div class="panel" data-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif>
                        <h3><span class="kunci w-{{ $kunci }}">{{ $r['nama'] }}</span></h3>
                        <div class="grafik"><canvas id="grafik-horizon-{{ $kunci }}" role="img"
                            aria-label="Average Displacement Error kapal bergerak kedua pendekatan dan acuan kecepatan tetap menurut horizon, {{ $r['nama'] }}"></canvas></div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ================================================================ 4. perbandingan kedua pendekatan --}}
    <section class="bagian" aria-labelledby="judul-banding">
        <p class="kicker">Perbandingan hasil</p>
        <h2 id="judul-banding">Perbandingan hasil kedua pendekatan</h2>
        <p>
            Galat dibandingkan pada lintasan dan titik awal prediksi yang sama, sehingga selisihnya murni berasal dari cara pengelompokan.
            Biaya komputasi pengelompokan ikut ditampilkan karena menentukan kelayakan pada koridor yang ramai.
        </p>
        <div class="bento">
            <div class="span-7 tumpuk-koridor">
                @foreach ($ringkasan as $kunci => $r)
                    @php
                        $b = data_get($r, 'pasangan.strata.bergerak');
                        $cv = data_get($r, 'uji.fda_bfpca.metrik.bergerak.cv.ADE_km');
                        $fdaPersen = (float) data_get($b, 'fda_lebih_baik_persen', 0);
                        $maks = $b ? max($b['ADE_fda'], $b['ADE_mds'], (float) $cv, 0.0001) * 1.08 : 1;
                    @endphp
                    <div class="panel" data-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif>
                        <div class="panel-kepala">
                            <div>
                                <h3><span class="kunci w-{{ $kunci }}">{{ $r['nama'] }}</span></h3>
                                <p>Average Displacement Error kapal bergerak, horizon {{ $utama }}</p>
                            </div>
                        </div>
                        @if ($b)
                            <div class="bar-susun" aria-label="Perbandingan Average Displacement Error">
                                @foreach ([['fda_bfpca', 'fda', $nama('fda_bfpca'), $b['ADE_fda']], ['mds_dtw', 'mds', $nama('mds_dtw'), $b['ADE_mds']], ['cv', 'cv', 'Acuan kecepatan tetap', $cv]] as [$w, $var, $label, $v])
                                    <div class="bar-susun-baris">
                                        <span class="kunci w-{{ $w }} kunci-bungkus">{{ $label }}</span>
                                        <span class="bar-jalur"><span class="bar-isi" style="--w: var(--{{ $var }}); width: {{ is_numeric($v) ? round($v / $maks * 100, 1) : 0 }}%"></span></span>
                                        <span class="angka">{{ Angka::desimal($v, 3) }} km</span>
                                    </div>
                                @endforeach
                            </div>

                            <h4 class="sub-judul">Porsi lintasan dengan galat lebih kecil</h4>
                            <div class="menang-kalah" role="img" aria-label="Porsi lintasan dengan galat lebih kecil: {{ $nama('fda_bfpca') }} {{ Angka::persen($fdaPersen, 1) }}, {{ $nama('mds_dtw') }} {{ Angka::persen(100 - $fdaPersen, 1) }}">
                                <span style="width: {{ round($fdaPersen, 2) }}%; background: var(--fda)"></span>
                                <span style="width: {{ round(100 - $fdaPersen, 2) }}%; background: var(--mds)"></span>
                            </div>
                            <div class="menang-kalah-ket menang-kalah-bungkus">
                                <span class="kunci w-fda_bfpca kunci-bungkus">{{ Angka::persen($fdaPersen, 1) }} lintasan</span>
                                <span class="kunci w-mds_dtw kunci-bungkus">{{ Angka::persen(100 - $fdaPersen, 1) }} lintasan</span>
                            </div>
                        @else
                            <p>Uji berpasangan {{ $utama }} belum tersedia untuk koridor ini.</p>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="panel span-5">
                <div class="panel-kepala">
                    <div>
                        <h3>Waktu komputasi pengelompokan</h3>
                        <p>Sumbu waktu memakai skala logaritmik.
                            <x-info label="Tentang waktu Multidimensional Scaling berbasis Dynamic Time Warping">Waktunya hanya mencakup perhitungan jarak Dynamic Time Warping di notebook, belum termasuk langkah Multidimensional Scaling. Perhitungan ini membandingkan setiap pasangan lintasan, sehingga tumbuh kuadratik terhadap jumlah lintasan.</x-info></p>
                    </div>
                </div>
                <div class="grafik grafik-pendek"><canvas id="grafik-waktu" role="img"
                    aria-label="Waktu komputasi kedua pendekatan per koridor, skala logaritmik"></canvas></div>
                <ul class="legenda legenda-grafik" style="margin-top: 0.75rem" aria-label="Keterangan warna batang">
                    @foreach ($metode as $km => $m)
                        <li><span class="kunci w-{{ $km }} kunci-bungkus">{{ $m['nama'] }}</span></li>
                    @endforeach
                </ul>
                <div class="gulir" style="margin-top: 0.5rem">
                    <table class="tabel tabel-rapat tabel-koridor">
                        <thead>
                        <tr>
                            <th scope="col">Pendekatan</th>
                            @foreach ($ringkasan as $kunci => $r)<th scope="col" class="angka" {!! $sel($kunci) !!}>{{ $r['nama'] }}</th>@endforeach
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($metode as $km => $m)
                            <tr>
                                <th scope="row"><span class="kunci w-{{ $km }} kunci-bungkus">{{ $m['nama'] }}</span></th>
                                @foreach ($ringkasan as $kunci => $r)<td class="angka" {!! $sel($kunci) !!}>{{ Angka::durasi(data_get($r, "embedding.{$km}.waktu_detik")) }}</td>@endforeach
                            </tr>
                        @endforeach
                        <tr>
                            <th scope="row">Perbandingan waktu</th>
                            @foreach ($ringkasan as $kunci => $r)
                                @php
                                    $tm = data_get($r, 'embedding.mds_dtw.waktu_detik');
                                    $tf = data_get($r, 'embedding.fda_bfpca.waktu_detik');
                                @endphp
                                <td class="angka" {!! $sel($kunci) !!}>{{ $tm && $tf ? Angka::bulat($tm / $tf).' kali' : Angka::KOSONG }}</td>
                            @endforeach
                        </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <p class="panel-kaki"><a href="{{ route('perbandingan') }}" class="panah">Lihat perbandingan lengkap per horizon</a></p>
    </section>

    {{-- ================================================================ 5. uji statistik --}}
    <section class="bagian" aria-labelledby="judul-uji">
        <p class="kicker">Uji statistik</p>
        <h2 id="judul-uji">Ringkasan uji statistik</h2>
        <p>
            Pengujian berlangsung dua tahap. Tahap pertama memastikan data uji kedua pendekatan setara, karena tiap pendekatan
            membagi lintasan menurut kelompoknya sendiri. Tahap kedua menguji apakah selisih galat kedua pendekatan berbeda nyata.
        </p>

        <h3 class="judul-tahap">Tahap 1. Kesetaraan data uji
            <x-info label="Tentang uji tahap 1">Permutational Multivariate Analysis of Variance (PERMANOVA) memeriksa apakah pusat sebaran lintasan uji bergeser. Permutational Multivariate Analysis of Dispersion (PERMDISP) memeriksa apakah keragamannya sama.</x-info></h3>
        <div class="kisi-koridor">
            @foreach ($ringkasan as $kunci => $r)
                <div class="kisi-koridor-isi" data-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif>
                    @include('komponen.uji-sebaran', ['kunci' => $kunci, 'nama' => $r['nama'], 'uji' => $r['uji_statistik']])
                </div>
            @endforeach
        </div>
        <p class="panel-kaki"><a href="{{ route('koridor') }}#judul-uji-sebaran" class="panah">Lihat rincian uji kesetaraan di halaman Koridor</a></p>

        <h3 class="judul-tahap">Tahap 2. Uji Diebold-Mariano pada horizon {{ $utama }}
            <x-info label="Tentang uji Diebold-Mariano">Uji ini membandingkan Average Displacement Error per lintasan kedua pendekatan. Statistik positif berarti galat Multidimensional Scaling berbasis Dynamic Time Warping lebih besar. Taraf signifikansi 5%.</x-info></h3>
        <div class="panel">
            <div class="gulir">
                <table class="tabel tabel-koridor">
                    <thead>
                    <tr>
                        <th scope="col">Ukuran</th>
                        @foreach ($ringkasan as $kunci => $r)<th scope="col" class="angka" {!! $sel($kunci) !!}><span class="kunci w-{{ $kunci }}">{{ $r['nama'] }}</span></th>@endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @php
                        $dmSemua = collect($ringkasan)->map(fn ($r) => UjiStatistik::dm($r['uji_statistik'], $utama));
                        $aturSemua = collect($ringkasan)->map(fn ($r) => UjiStatistik::aturanDm($r['uji_statistik']));
                    @endphp
                    <tr>
                        <th scope="row">Statistik Diebold-Mariano</th>
                        @foreach ($ringkasan as $kunci => $r)<td class="angka" {!! $sel($kunci) !!}>{{ $dmSemua[$kunci] ? Angka::desimal($dmSemua[$kunci]['statistik'], 4) : Angka::KOSONG }}</td>@endforeach
                    </tr>
                    <tr>
                        <th scope="row">Nilai p</th>
                        @foreach ($ringkasan as $kunci => $r)<td class="angka" {!! $sel($kunci) !!}>{{ $dmSemua[$kunci] ? Angka::nilaiP($dmSemua[$kunci]['p']) : Angka::KOSONG }}</td>@endforeach
                    </tr>
                    <tr>
                        <th scope="row">Status pada taraf 5%</th>
                        @foreach ($ringkasan as $kunci => $r)
                            <td class="angka" {!! $sel($kunci) !!}>
                                @if ($dmSemua[$kunci])
                                    <span class="tanda {{ $dmSemua[$kunci]['signifikan'] ? 'tanda-signifikan' : 'tanda-tidak' }}">{{ $dmSemua[$kunci]['signifikan'] ? 'Signifikan' : 'Tidak signifikan' }}</span>
                                @else
                                    Belum diuji
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <th scope="row">Galat lebih rendah</th>
                        @foreach ($ringkasan as $kunci => $r)
                            <td class="angka sel-teks" {!! $sel($kunci) !!}>{{ $dmSemua[$kunci] ? $nama($dmSemua[$kunci]['unggul']) : Angka::KOSONG }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <th scope="row">Pengaturan uji</th>
                        @foreach ($ringkasan as $kunci => $r)
                            <td class="angka sel-teks" {!! $sel($kunci) !!}>Uji {{ $aturSemua[$kunci]['sisi'] }}, h = {{ $aturSemua[$kunci]['h'] }}{{ $aturSemua[$kunci]['hln'] ? ', koreksi Harvey-Leybourne-Newbold' : '' }}</td>
                        @endforeach
                    </tr>
                    </tbody>
                </table>
            </div>

            <details class="rincian" style="margin-top: 1.25rem">
                <summary>Rincian uji berpasangan</summary>
                <div class="rincian-isi">
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-koridor">
                            <thead>
                            <tr>
                                <th scope="col">Ukuran</th>
                                @foreach ($ringkasan as $kunci => $r)<th scope="col" class="angka" {!! $sel($kunci) !!}>{{ $r['nama'] }}</th>@endforeach
                            </tr>
                            </thead>
                            <tbody>
                            @php
                                $rinci = [
                                    ['Jendela prediksi kapal bergerak', fn ($b, $s, $cv) => Angka::bulat(data_get($b, 'n_jendela'))],
                                    ['Lintasan uji bersama', fn ($b, $s, $cv) => Angka::bulat(data_get($b, 'n_lintasan'))],
                                    ['Selang kepercayaan 95% selisih Average Displacement Error', fn ($b, $s, $cv) => $rentang(data_get($b, 'ci95_selisih_ADE_km')).' km'],
                                    ['Median selisih Average Displacement Error per lintasan', fn ($b, $s, $cv) => Angka::desimal(data_get($b, 'median_selisih_ADE'), 4).' km'],
                                    ['Final Displacement Error, '.$nama('fda_bfpca'), fn ($b, $s, $cv) => Angka::desimal(data_get($b, 'FDE_fda'), 3).' km'],
                                    ['Final Displacement Error, '.$nama('mds_dtw'), fn ($b, $s, $cv) => Angka::desimal(data_get($b, 'FDE_mds'), 3).' km'],
                                    ['Average Displacement Error semua jendela, '.$nama('fda_bfpca'), fn ($b, $s, $cv) => Angka::desimal(data_get($s, 'ADE_fda'), 3).' km'],
                                    ['Average Displacement Error semua jendela, '.$nama('mds_dtw'), fn ($b, $s, $cv) => Angka::desimal(data_get($s, 'ADE_mds'), 3).' km'],
                                    ['Acuan kecepatan tetap pada jendela uji '.$nama('fda_bfpca'), fn ($b, $s, $cv) => Angka::desimal($cv, 3).' km'],
                                ];
                            @endphp
                            @foreach ($rinci as [$label, $nilai])
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    @foreach ($ringkasan as $kunci => $r)
                                        <td class="angka" {!! $sel($kunci) !!}>{{ $nilai(data_get($r, 'pasangan.strata.bergerak'), data_get($r, 'pasangan.strata.semua'), data_get($r, 'uji.fda_bfpca.metrik.bergerak.cv.ADE_km')) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki">
                        Selang kepercayaan dihitung dengan bootstrap per lintasan. Selisih adalah galat Functional Data Analysis dengan
                        Bivariate Functional Principal Component Analysis dikurangi galat pendekatan lainnya.
                        Selisih negatif berarti Functional Data Analysis dengan Bivariate Functional Principal Component Analysis lebih akurat.
                    </p>
                </div>
            </details>
        </div>
    </section>

    {{-- ================================================================ 6. kesimpulan utama --}}
    <section class="bagian" aria-labelledby="judul-kesimpulan">
        <p class="kicker">Kesimpulan</p>
        <h2 id="judul-kesimpulan">Kesimpulan utama</h2>
        <p>Kesimpulan berikut hanya merangkum angka yang sudah ditampilkan di bagian sebelumnya.</p>
        <div class="kisi-koridor">
            @foreach ($ringkasan as $kunci => $r)
                @php
                    $b = data_get($r, 'pasangan.strata.bergerak');
                    $dm = UjiStatistik::dm($r['uji_statistik'], $utama);
                    $sb = UjiStatistik::sebaran($r['uji_statistik']);
                    $fdaPersen = (float) data_get($b, 'fda_lebih_baik_persen', 0);
                    $rataFda = $b && $b['ADE_fda'] < $b['ADE_mds'];
                    $mayoritasFda = $fdaPersen > 50;
                    $tm = data_get($r, 'embedding.mds_dtw.waktu_detik');
                    $tf = data_get($r, 'embedding.fda_bfpca.waktu_detik');
                    // galat bertambah seiring horizon untuk kedua pendekatan (dibaca dari titik grafik)
                    $naik = collect($r['uji_horizon'])->every(function ($u) {
                        $titik = collect((array) $u)->sortBy('menit')->map(fn ($h) => data_get($h, 'metrik.bergerak.model.ADE_km'))->filter(fn ($v) => is_numeric($v))->values();
                        return $titik->count() > 1 && $titik->last() > $titik->first();
                    });
                @endphp
                <article class="panel kesimpulan" data-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif aria-label="Kesimpulan {{ $r['nama'] }}">
                    <h3><span class="kunci w-{{ $kunci }}">{{ $r['nama'] }}</span></h3>
                    @if ($b)
                        <ol class="kesimpulan-daftar">
                            <li>
                                <strong>Rata-rata galat {{ $nama($rataFda ? 'fda_bfpca' : 'mds_dtw') }} lebih kecil.</strong>
                                Nilainya {{ Angka::desimal($rataFda ? $b['ADE_fda'] : $b['ADE_mds'], 3) }} km, dibanding
                                {{ Angka::desimal($rataFda ? $b['ADE_mds'] : $b['ADE_fda'], 3) }} km pada pendekatan lainnya.
                            </li>
                            <li>
                                <strong>{{ $nama($mayoritasFda ? 'fda_bfpca' : 'mds_dtw') }} lebih akurat pada {{ Angka::persen($mayoritasFda ? $fdaPersen : 100 - $fdaPersen, 1) }} lintasan.</strong>
                                @if ($rataFda !== $mayoritasFda)
                                    Arahnya berbeda dengan rata-rata karena segelintir lintasan bergalat besar ikut menggeser rata-rata.
                                @else
                                    Arahnya sejalan dengan rata-rata galat.
                                @endif
                            </li>
                            @if ($dm)
                                <li>
                                    @if ($dm['signifikan'])
                                        <strong>Selisih galat signifikan secara statistik.</strong>
                                        Uji Diebold-Mariano memberi nilai p {{ Angka::nilaiP($dm['p']) }}, jadi {{ $nama($dm['unggul']) }} lebih akurat.
                                    @else
                                        <strong>Selisih galat tidak signifikan secara statistik.</strong>
                                        Uji Diebold-Mariano memberi nilai p {{ Angka::nilaiP($dm['p']) }}, jadi akurasi kedua pendekatan setara pada horizon {{ $utama }}.
                                    @endif
                                </li>
                            @endif
                            @if ($sb['tersedia'])
                                <li><strong>{{ UjiStatistik::kesimpulanSebaran($sb['utama'])[0] }}</strong> {{ UjiStatistik::kesimpulanSebaran($sb['utama'])[1] }}</li>
                            @endif
                            @if ($naik)
                                <li><strong>Galat kedua pendekatan bertambah seiring panjang horizon.</strong> Makin jauh posisi yang diprediksi, makin besar galatnya.</li>
                            @endif
                            @if ($tm && $tf && $tf < $tm)
                                <li>
                                    <strong>Pengelompokan {{ $nama('fda_bfpca') }} {{ Angka::bulat($tm / $tf) }} kali lebih cepat.</strong>
                                    Selisih ini makin penting pada koridor yang ramai.
                                </li>
                            @endif
                        </ol>
                    @else
                        <p>Kesimpulan belum tersedia karena uji berpasangan {{ $utama }} belum ada untuk koridor ini.</p>
                    @endif
                </article>
            @endforeach
        </div>
    </section>

    {{-- ================================================================ 7. prediksi dengan model terlatih --}}
    <section class="bagian bagian-inferensi" aria-labelledby="judul-prediksi">
        <p class="kicker">Inferensi</p>
        <h2 id="judul-prediksi">Prediksi dengan model terlatih</h2>
        <p>Model hasil notebook digunakan untuk memprediksi data Automatic Identification System baru tanpa pelatihan ulang.</p>

        <div class="kisi-inferensi">
            {{-- kolom kiri: model bawaan tiap koridor --}}
            <div class="panel">
                <h3>Model bawaan per koridor</h3>
                <div class="gulir" style="margin-top: 1rem">
                    <table class="tabel tabel-model">
                        <thead><tr><th scope="col">Koridor</th>@foreach ($metode as $m)<th scope="col">{{ $m['nama'] }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach ($ringkasan as $kunci => $r)
                            <tr>
                                <th scope="row">{{ $r['nama'] }}</th>
                                @foreach ($metode as $km => $m)
                                    @php $aktif = optional($modelAktif->get($kunci))->firstWhere('metode', $km); @endphp
                                    <td>
                                        @if ($aktif)
                                            <span class="model-isi">{{ $aktif->labelHorizon() }}, {{ $aktif->jumlah_klaster }} kelompok</span>
                                            @if ($aktif->contoh) <span class="model-status">Contoh sintetis</span> @endif
                                        @else
                                            <span class="model-status model-status-netral">Belum ada</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- kolom kanan: prediksi terbaru atau keadaan kosong --}}
            <div class="panel panel-prediksi-terbaru">
                <h3>Prediksi terbaru</h3>
                @if ($prediksiTerbaru->isEmpty())
                    <div class="kosong-prediksi">
                        <svg viewBox="0 0 48 48" width="48" height="48" fill="none" aria-hidden="true">
                            <path d="M13 5.5H29L37 13.5V40C37 41.4 35.9 42.5 34.5 42.5H13C11.6 42.5 10.5 41.4 10.5 40V8C10.5 6.6 11.6 5.5 13 5.5Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                            <path d="M29 5.5V13.5H37" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                            <path d="M17 34V28M23.5 34V22M30 34V25.5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>
                        </svg>
                        <p class="kosong-prediksi-judul">Belum ada prediksi</p>
                        <p>Jalankan prediksi untuk melihat hasil terbaru di sini.</p>
                        <a class="panah" href="{{ route('prediksi.index') }}">Buka panel Prediksi</a>
                    </div>
                @else
                    <div class="gulir" style="margin-top: 1rem">
                        <table class="tabel tabel-model">
                            <thead><tr><th scope="col">Data</th>@foreach ($metode as $m)<th scope="col" class="angka">Average Displacement Error, {{ $m['nama'] }}</th>@endforeach</tr></thead>
                            <tbody>
                            @foreach ($prediksiTerbaru as $p)
                                <tr>
                                    <th scope="row">
                                        <a href="{{ route('prediksi.show', $p) }}">{{ $p->judul }}</a>
                                        <span class="model-status model-status-netral">{{ $p->namaKoridor() }}, {{ $p->created_at->translatedFormat('j M Y H.i') }}</span>
                                    </th>
                                    @foreach ($metode as $km => $m)
                                        <td class="angka">{{ $p->ade($km) === null ? Angka::KOSONG : Angka::desimal($p->ade($km), 3).' km' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki"><a class="panah" href="{{ route('prediksi.index') }}">Buka panel Prediksi</a></p>
                @endif
            </div>
        </div>

        {{-- satu-satunya akses login di area ini (tautan di kaki halaman tidak diulang) --}}
        <p class="info-pengelola">
            @auth
                <a href="{{ route('model.index') }}">Kelola model terlatih</a> untuk mengunggah model dan menjalankan prediksi.
            @else
                <a href="{{ route('login') }}">Masuk sebagai pengelola</a> untuk mengunggah model dan menjalankan prediksi.
            @endauth
        </p>
    </section>
@endsection

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/ringkasan.css')">
@endpush

@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/beranda.js')" defer></script>
@endpush
