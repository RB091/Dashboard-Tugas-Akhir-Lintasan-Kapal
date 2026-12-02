@extends('tata-letak.utama')

@section('judul', 'Beranda')
@section('deskripsi', 'Analisis pergerakan dan prediksi lintasan kapal di Selat Sunda dan Selat Madura berbasis data Automatic Identification System.')

@php
    use App\Support\Angka;
    use App\Support\UjiStatistik;
    use Illuminate\Support\Carbon;

    $kerangka = $meta['kerangka'] ?? [];
    $hari = data_get($meta, 'periode.hari', 31);
    $tanggal = fn ($t) => $t ? Carbon::parse($t)->locale('id')->translatedFormat('j F Y') : null;
    $periode = trim(($tanggal(data_get($meta, 'periode.mulai')) ?? '').' sampai '.($tanggal(data_get($meta, 'periode.selesai')) ?? ''));
    $maksH = Angka::bulat(max($horizon ?: [10]));
    $daftarHorizon = collect($horizon)->map(fn ($m) => Angka::bulat($m))->implode(', ');
    $daftarHorizon = preg_replace('/, (\d+)$/', ', dan $1', $daftarHorizon);
    $totalTitik = collect($koridor)->sum('titik');
    $totalLintasan = collect($koridor)->sum(fn ($k) => (int) data_get($k, 'lintasan.untuk_model', 0));
    $juta = fn ($n, $d = 2) => Angka::desimal($n / 1e6, $d);
    $metode = config('msife.metode');
    $konteks = config('konteks');
    $interval = Angka::bulat(($kerangka['interval_s'] ?? 60) / 60);

    // Komposisi kelas transponder per titik, 100 kotak (pembulatan sisa terbesar).
    $waffle = function (array $persen) {
        $kelas = ['A' => $persen['A'] ?? 0, 'B' => $persen['B'] ?? 0, '-' => $persen['Tidak diketahui'] ?? 0];
        $kotak = array_map(fn ($p) => (int) floor($p), $kelas);
        $pecahan = array_map(fn ($p) => $p - floor($p), $kelas);
        arsort($pecahan);
        foreach (array_slice(array_keys($pecahan), 0, max(0, 100 - array_sum($kotak))) as $k) {
            $kotak[$k]++;
        }
        $sel = [];
        foreach ($kotak as $k => $n) {
            $sel = array_merge($sel, array_fill(0, $n, $k));
        }

        return array_slice($sel, 0, 100);
    };
    $warnaKelas = ['A' => '#0f2740', 'B' => '#0891b2', '-' => '#cdd6e1'];

    // Jendela contoh tahap pemodelan: proyeksi lokal (meter) yang dipaskan ke kotak SVG dengan skala sama.
    $contoh = data_get($koridor, 'sunda.contoh');
    $sketsa = null;
    if ($contoh) {
        $h10 = collect(array_keys((array) ($contoh['prediksi']['mds_dtw'] ?? [])))->last();
        // garis aktual dan prediksi disambung ke titik awal prediksi (titik terakhir riwayat)
        $awalPred = array_slice($contoh['konteks'] ?? [], -1);
        $garis = [
            'konteks' => $contoh['konteks'] ?? [],
            'asli' => array_merge($awalPred, $contoh['asli'] ?? []),
            'mds_dtw' => array_merge($awalPred, data_get($contoh, "prediksi.mds_dtw.{$h10}", [])),
            'fda_bfpca' => array_merge($awalPred, data_get($contoh, "prediksi.fda_bfpca.{$h10}", [])),
        ];
        $semua = collect($garis)->flatten(1)->filter(fn ($p) => is_array($p) && count($p) === 2);
        if ($semua->isNotEmpty()) {
            $lat0 = $semua->avg(fn ($p) => $p[1]);
            $lon0 = $semua->avg(fn ($p) => $p[0]);
            $ke = fn ($p) => [($p[0] - $lon0) * cos(deg2rad($lat0)) * 111320, ($p[1] - $lat0) * 110574];
            $m = $semua->map($ke);
            [$x0, $x1, $y0, $y1] = [$m->min(0), $m->max(0), $m->min(1), $m->max(1)];
            [$lebar, $tinggi, $tepi] = [460, 250, 28];
            $skala = min(($lebar - 2 * $tepi) / max($x1 - $x0, 1), ($tinggi - 2 * $tepi) / max($y1 - $y0, 1));
            $dx = ($lebar - ($x1 - $x0) * $skala) / 2;
            $dy = ($tinggi - ($y1 - $y0) * $skala) / 2;
            $titik = fn ($p) => [round($dx + ($ke($p)[0] - $x0) * $skala, 1), round($tinggi - $dy - ($ke($p)[1] - $y0) * $skala, 1)];
            $batangM = collect([50, 100, 200, 250, 500, 1000, 2000, 5000])->first(fn ($v) => $v * $skala >= 60) ?? 5000;
            $sketsa = [
                'lebar' => $lebar, 'tinggi' => $tinggi,
                'garis' => collect($garis)->map(fn ($g) => collect($g)->map($titik)->map(fn ($p) => implode(',', $p))->implode(' '))->all(),
                'awal' => $titik(end($garis['konteks']) ?: $garis['asli'][0]),
                'batang' => ['meter' => $batangM, 'px' => round($batangM * $skala, 1)],
                'h' => $h10,
            ];
        }
    }

    $panel = [
        ['beranda', 'Ringkasan', 'Indikator utama, perubahan galat menurut horizon, hasil uji statistik, dan kesimpulan penelitian.'],
        ['koridor', 'Koridor', 'Karakteristik Selat Sunda dan Selat Madura, peta lintasan, kualitas data, dan tabel data pemodelan.'],
        ['perbandingan', 'Perbandingan Metode', 'Pengelompokan lintasan, waktu komputasi, akurasi prediksi, dan evaluasi statistik kedua pendekatan.'],
        ['prediksi.index', 'Prediksi', 'Peta lintasan aktual dan prediksi untuk tiap horizon, beserta perubahan galatnya.'],
        ['risiko', 'Risiko Tabrakan', 'Pasangan kapal, jarak dan waktu pendekatan terdekat, serta ketepatan peringatan risiko.'],
    ];
@endphp

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/beranda.css')">
@endpush

@section('isi')
    {{-- ================================================================ 1. pengantar penelitian --}}
    <header class="kepala-panel beranda-kepala">
        <div class="kepala-halaman">
            <p class="kicker">Data Automatic Identification System, {{ $periode }}</p>
            <h1>Analisis Pergerakan dan Prediksi Lintasan Kapal</h1>
            <p>
                Aplikasi ini menganalisis pergerakan kapal di Selat Sunda dan Selat Madura serta mengelompokkan karakteristik lintasannya.
                Dua pendekatan pemodelan dibandingkan untuk memprediksi posisi kapal hingga {{ $maksH }} menit ke depan.
            </p>
        </div>
        <div class="aksi">
            <a class="tombol" href="{{ route('beranda') }}">Buka Ringkasan</a>
            <a class="tombol tombol-garis" href="{{ route('prediksi.index') }}">Lihat Prediksi</a>
        </div>
        <aside class="beranda-sumber" aria-label="Ringkasan sumber data">
            <p class="label-kecil">Sumber data penelitian</p>
            <dl class="fakta">
                <dt>Data</dt><dd>Automatic Identification System</dd>
                <dt>Periode</dt><dd>{{ Angka::bulat($hari) }} hari, Agustus 2026</dd>
                <dt>Interval lintasan</dt><dd>{{ $interval }} menit</dd>
                <dt>Pendekatan dibandingkan</dt><dd>{{ count($metode) }}</dd>
                <dt>Kerangka model</dt><dd>Improved Density Clustering with Mapping and Spatial Accessibility dan Multi-Source Information Fusion Enhanced Network</dd>
            </dl>
        </aside>
    </header>

    {{-- ================================================================ 2. ringkasan penelitian --}}
    <section class="beranda-indikator" aria-labelledby="judul-indikator">
        <h2 id="judul-indikator" class="tersembunyi-visual">Indikator utama penelitian</h2>
        <div class="kpi-deret kpi-deret-6">
            <div class="kpi">
                <p class="kpi-label">Titik laporan Automatic Identification System</p>
                <p class="kpi-angka">{{ $juta($totalTitik) }}<small>juta</small></p>
                <p class="kpi-ket">selama {{ Angka::bulat($hari) }} hari di dua koridor</p>
            </div>
            @foreach ($koridor as $k)
                <div class="kpi">
                    <p class="kpi-label">Kapal di {{ $k['nama'] }}
                        @if ($loop->first)
                            <x-info label="Tentang jumlah kapal">Jumlah identitas Maritime Mobile Service Identity yang berbeda. Kapal yang melintas di kedua koridor terhitung di masing-masing koridor, sehingga keduanya tidak dijumlahkan.</x-info>
                        @endif
                    </p>
                    <p class="kpi-angka">{{ Angka::bulat($k['mmsi']) }}</p>
                    <p class="kpi-ket">identitas Maritime Mobile Service Identity</p>
                </div>
            @endforeach
            <div class="kpi">
                <p class="kpi-label">Lintasan hasil pemodelan</p>
                <p class="kpi-angka">{{ Angka::bulat($totalLintasan) }}</p>
                <p class="kpi-ket">{{ collect($koridor)->map(fn ($k) => Angka::bulat(data_get($k, 'lintasan.untuk_model')).' di '.$k['nama'])->implode(' dan ') }}</p>
            </div>
            <div class="kpi">
                <p class="kpi-label">Wilayah perairan</p>
                <p class="kpi-angka">{{ count($koridor) }}</p>
                <p class="kpi-ket">{{ collect($koridor)->pluck('nama')->implode(' dan ') }}</p>
            </div>
            <div class="kpi">
                <p class="kpi-label">Horizon prediksi maksimum</p>
                <p class="kpi-angka">{{ $maksH }}<small>menit</small></p>
                <p class="kpi-ket">diuji pada horizon {{ $daftarHorizon }} menit</p>
            </div>
        </div>
    </section>

    {{-- ================================================================ 3. peta geografis interaktif --}}
    <section class="bagian" aria-labelledby="judul-peta">
        <div class="kepala-baris beranda-judul-baris">
            <div>
                <p class="kicker">Peta geografis</p>
                <h2 id="judul-peta">Lintasan kapal di dua koridor perairan</h2>
                <p class="beranda-lead">
                    Semua garis di peta berasal dari koordinat Automatic Identification System. Pilih wilayah, lalu nyalakan atau matikan
                    lapisan untuk membandingkan lintasan aktual, hasil pengelompokan, dan prediksi.
                </p>
            </div>
            <div class="sakelar" role="group" aria-label="Pilih wilayah peta">
                @foreach ($koridor as $kunci => $k)
                    <button type="button" data-wilayah="{{ $kunci }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $k['nama'] }}</button>
                @endforeach
            </div>
        </div>

        <div class="peta-tata">
            <div class="peta peta-beranda" id="peta-beranda" tabindex="0" role="application"
                 aria-label="Peta geografis lintasan kapal Selat Sunda dan Selat Madura dengan lapisan lintasan aktual, hasil pengelompokan, dan prediksi">
                <noscript><p class="peta-kosong">Peta interaktif membutuhkan JavaScript.</p></noscript>
            </div>

            <aside class="peta-samping" aria-label="Kendali dan keterangan peta">
                <fieldset class="lapis-beranda">
                    <legend>Lapisan data</legend>
                    <label><input type="checkbox" data-lapis="uji" checked><span class="kunci kunci-garis w-asli">Lintasan aktual (uji)</span></label>
                    <label><input type="checkbox" data-lapis="klaster" checked><span class="kunci kunci-garis kunci-klaster">Hasil pengelompokan</span></label>
                    <div class="lapis-sub" role="group" aria-label="Pendekatan pengelompokan">
                        @foreach ($metode as $m => $atur)
                            <label class="lapis-radio"><input type="radio" name="klaster-metode" value="{{ $m }}" @checked($loop->first)><span>{{ $atur['nama'] }}</span></label>
                        @endforeach
                    </div>
                    @foreach ($metode as $m => $atur)
                        <label><input type="checkbox" data-lapis="{{ $m }}" checked><span class="kunci {{ $m === 'mds_dtw' ? 'kunci-putus' : 'kunci-titik' }} w-{{ $m }}">Prediksi {{ $atur['nama'] }}</span></label>
                    @endforeach
                </fieldset>

                <div>
                    <p class="label-kecil" id="label-horizon-peta">Horizon prediksi</p>
                    <div class="sakelar sakelar-kecil" role="group" aria-labelledby="label-horizon-peta">
                        @foreach ($horizon as $h)
                            <button type="button" data-horizon-peta="{{ $h }}" aria-pressed="{{ $loop->last ? 'true' : 'false' }}">{{ Angka::bulat($h) }} menit</button>
                        @endforeach
                    </div>
                </div>

                <div class="legenda-klaster" id="legenda-klaster" aria-live="polite"></div>

                @foreach ($koridor as $kunci => $k)
                    <dl class="fakta info-wilayah" data-info-wilayah="{{ $kunci }}" @unless ($loop->first) hidden @endunless>
                        <dt>Kondisi jalur</dt><dd>{{ data_get($konteks, "koridor.{$kunci}.regulasi_singkat") }}</dd>
                        <dt>Titik laporan</dt><dd>{{ $juta($k['titik']) }} juta</dd>
                        <dt>Lintasan pemodelan</dt><dd>{{ Angka::bulat(data_get($k, 'lintasan.untuk_model')) }}</dd>
                        @foreach ($metode as $m => $atur)
                            <dt>Kelompok lintasan, {{ $atur['nama'] }}</dt><dd>{{ Angka::bulat(data_get($k, "embedding.{$m}.n_klaster")) }}</dd>
                        @endforeach
                    </dl>
                @endforeach
            </aside>
        </div>
        <p class="peta-keterangan" id="keterangan-peta">
            Lintasan aktual adalah lintasan uji bersama kedua pendekatan. Garis prediksi dimulai dari posisi kapal setelah riwayat enam menit,
            pada jendela dengan perpindahan terbesar di tiap lintasan.
            <x-info label="Tentang data peta">Cuplikan hasil pengelompokan memuat paling banyak 60 lintasan per pendekatan per koridor, diambil bergiliran dari tiap kelompok dan diperjarang agar halaman ringan. Peta dasar bawaan Esri World Ocean Base, dengan pilihan OpenStreetMap atau garis pantai Natural Earth tanpa internet melalui tombol lapisan di pojok kanan bawah.</x-info>
        </p>
    </section>

    {{-- ================================================================ 4. karakteristik dua wilayah --}}
    <section class="bagian" aria-labelledby="judul-wilayah">
        <p class="kicker">Lokasi kajian</p>
        <h2 id="judul-wilayah">{{ $konteks['alasan']['judul'] }}</h2>
        <p>{{ implode(' ', $konteks['alasan']['kalimat']) }}</p>

        <div class="banding-wilayah" role="table" aria-label="Perbandingan karakteristik Selat Sunda dan Selat Madura">
            <div class="bw-baris bw-kepala" role="row">
                <span role="columnheader"><span class="tersembunyi-visual">Aspek</span></span>
                @foreach ($koridor as $kunci => $k)
                    <span role="columnheader" class="bw-koridor" style="--w: {{ $k['warna'] }}">{{ $k['nama'] }}</span>
                @endforeach
            </div>
            @php
                $barisWilayah = [
                    'Karakteristik geografis' => fn ($kunci, $k) => data_get($konteks, "koridor.{$kunci}.blok.Geografi.0").' '.data_get($konteks, "koridor.{$kunci}.blok.Geografi.1"),
                    'Pola lalu lintas' => fn ($kunci, $k) => data_get($konteks, "koridor.{$kunci}.sorotan.angka").' '.data_get($konteks, "koridor.{$kunci}.sorotan.satuan").'. '
                        .data_get($konteks, "koridor.{$kunci}.sorotan.ket").' '.implode(' ', array_slice((array) data_get($konteks, "koridor.{$kunci}.ringkas", []), 0, 2)),
                    'Kondisi jalur pelayaran' => fn ($kunci, $k) => data_get($konteks, "koridor.{$kunci}.regulasi_singkat").'. '.data_get($konteks, "koridor.{$kunci}.blok.Regulasi.1"),
                    'Karakteristik data' => fn ($kunci, $k) => $juta($k['titik']).' juta titik dari '.Angka::bulat($k['mmsi']).' kapal. Kelas A mengisi '.Angka::persen($k['titik_a_persen'], 1).' titik dengan jeda lapor rata-rata '.Angka::desimal(data_get($k, 'jeda.A.rata_menit'), 1).' menit.',
                    'Hasil pengolahan' => fn ($kunci, $k) => Angka::bulat(data_get($k, 'lintasan.untuk_model')).' lintasan untuk pemodelan, '.collect($metode)->map(fn ($a, $m) => Angka::bulat(data_get($k, "embedding.{$m}.n_klaster")).' kelompok dengan '.$a['nama'])->implode(' dan ').'.',
                ];
            @endphp
            @foreach ($barisWilayah as $judul => $isi)
                <div class="bw-baris" role="row">
                    <span role="rowheader" class="bw-aspek">{{ $judul }}</span>
                    @foreach ($koridor as $kunci => $k)
                        <span role="cell" class="bw-sel"><span class="bw-sel-koridor" aria-hidden="true" style="--w: {{ $k['warna'] }}">{{ $k['nama'] }}</span>{{ $isi($kunci, $k) }}</span>
                    @endforeach
                </div>
            @endforeach
        </div>
        <p class="rujukan">
            Rujukan {{ collect($konteks['koridor'])->pluck('sumber')->flatten()->unique()->take(4)->implode(', ') }}.
            Profil lengkap tiap perairan ada di halaman <a href="{{ route('koridor') }}">Koridor</a>.
        </p>
    </section>

    {{-- ================================================================ 5. alur penelitian --}}
    <section class="bagian" aria-labelledby="judul-alur">
        <p class="kicker">Alur penelitian</p>
        <h2 id="judul-alur">Dari {{ $juta($totalTitik) }} juta titik laporan ke evaluasi risiko tabrakan</h2>
        <p>Penelitian berjalan dalam lima tahap. Pilih tahap untuk melihat penjelasan, visual pendukung, dan hasilnya.</p>

        <div class="tab-daftar alur-tab" role="tablist" data-tab="alur" aria-label="Tahap penelitian">
            @foreach (['Pemeriksaan data', 'Interpolasi', 'Pengelompokan', 'Pemodelan', 'Evaluasi'] as $i => $nama)
                <button type="button" role="tab" id="tab-alur-{{ $i + 1 }}" aria-controls="alur-{{ $i + 1 }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">
                    <span class="tab-no">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>{{ $nama }}
                </button>
            @endforeach
        </div>

        {{-- tahap 1 --}}
        <div class="alur-panel" role="tabpanel" id="alur-1" aria-labelledby="tab-alur-1">
            <div class="alur-teks">
                <h3>Pengumpulan dan pemeriksaan data kapal</h3>
                <p>
                    Laporan Automatic Identification System selama {{ Angka::bulat($hari) }} hari dikumpulkan untuk dua koridor, lalu diperiksa
                    kelengkapan dan kewajarannya. Selat Sunda didominasi transponder Kelas A. Selat Madura memuat lebih banyak Kelas B,
                    yang tidak mengirim Navigation Status, Rate of Turn, dan Special Manoeuvre Indicator.
                </p>
                <dl class="alur-angka">
                    @foreach ($koridor as $k)
                        <div><dt>Titik di {{ $k['nama'] }}</dt><dd>{{ $juta($k['titik']) }} juta</dd></div>
                        <div><dt>Kapal di {{ $k['nama'] }}</dt><dd>{{ Angka::bulat($k['mmsi']) }}</dd></div>
                    @endforeach
                </dl>
            </div>
            <figure class="alur-visual">
                <figcaption>Komposisi titik laporan menurut kelas transponder, satu kotak mewakili 1% titik</figcaption>
                <svg viewBox="0 0 460 248" role="img" aria-label="Komposisi kelas transponder titik laporan Selat Sunda dan Selat Madura">
                    @foreach (array_keys($koridor) as $i => $kunci)
                        @php $sel = $waffle($koridor[$kunci]['kelas_titik_persen'] ?? []); $x0 = 10 + $i * 240; @endphp
                        <text x="{{ $x0 }}" y="14" class="svg-judul">{{ $koridor[$kunci]['nama'] }}</text>
                        @foreach ($sel as $j => $kelas)
                            <rect x="{{ $x0 + ($j % 10) * 20 }}" y="{{ 26 + intdiv($j, 10) * 20 }}" width="17" height="17" rx="3" fill="{{ $warnaKelas[$kelas] }}"/>
                        @endforeach
                        <text x="{{ $x0 }}" y="244" class="svg-teks">Kelas A {{ Angka::persen($koridor[$kunci]['titik_a_persen'], 1) }}, Kelas B {{ Angka::persen($koridor[$kunci]['titik_b_persen'], 1) }}</text>
                    @endforeach
                </svg>
                <div class="legenda">
                    <span class="kunci" style="--w: {{ $warnaKelas['A'] }}">Kelas A</span>
                    <span class="kunci" style="--w: {{ $warnaKelas['B'] }}">Kelas B</span>
                    <span class="kunci" style="--w: {{ $warnaKelas['-'] }}">Kelas tidak diketahui</span>
                </div>
            </figure>
        </div>

        {{-- tahap 2 --}}
        <div class="alur-panel" role="tabpanel" id="alur-2" aria-labelledby="tab-alur-2" hidden>
            <div class="alur-teks">
                <h3>Interpolasi lintasan ke interval {{ $interval }} menit</h3>
                <p>
                    Laporan datang dengan jeda yang tidak beraturan. Setelah dibersihkan dan dipecah per perjalanan, tiap lintasan
                    diinterpolasi dengan Hermite Cubic Spline Interpolation ke grid waktu seragam {{ $interval }} menit.
                </p>
                <dl class="alur-angka">
                    @foreach ($koridor as $k)
                        <div><dt>Jeda rata-rata Kelas A, {{ $k['nama'] }}</dt><dd>{{ Angka::desimal(data_get($k, 'jeda.A.rata_menit'), 1) }} menit</dd></div>
                        <div><dt>Jeda rata-rata Kelas B, {{ $k['nama'] }}</dt><dd>{{ Angka::desimal(data_get($k, 'jeda.B.rata_menit'), 1) }} menit</dd></div>
                    @endforeach
                </dl>
            </div>
            <figure class="alur-visual">
                <figcaption>Jumlah titik sebelum dan sesudah interpolasi, dalam juta titik</figcaption>
                @php $maksTitik = max(1, collect($koridor)->max(fn ($k) => data_get($k, 'lintasan.titik_interpolasi', 0))); @endphp
                <div class="batang-alur">
                    @foreach ($koridor as $k)
                        <p class="batang-alur-judul">{{ $k['nama'] }}</p>
                        @foreach (['titik_asli' => 'Titik lintasan sebelum interpolasi', 'titik_interpolasi' => 'Titik setelah interpolasi '.$interval.' menit'] as $kol => $nama)
                            @php $v = (float) data_get($k, "lintasan.{$kol}", 0); @endphp
                            <div class="bar-baris bar-alur">
                                <span>{{ $nama }}</span>
                                <span class="bar-jalur"><span class="bar-isi" style="--w: {{ $kol === 'titik_asli' ? '#7b8698' : '#0f2740' }}; width: {{ round($v / $maksTitik * 100, 1) }}%"></span></span>
                                <span class="angka">{{ $juta($v) }}</span>
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </figure>
        </div>

        {{-- tahap 3 --}}
        <div class="alur-panel" role="tabpanel" id="alur-3" aria-labelledby="tab-alur-3" hidden>
            <div class="alur-teks">
                <h3>Pengelompokan pola lintasan</h3>
                <p>
                    Multidimensional Scaling berbasis Dynamic Time Warping mengukur kemiripan lintasan sebagai deret waktu.
                    Functional Data Analysis dengan Bivariate Functional Principal Component Analysis memperlakukannya sebagai kurva kontinu.
                    Keduanya meringkas tiap lintasan menjadi titik dua dimensi, lalu Improved Density Clustering with Mapping and Spatial
                    Accessibility mengelompokkan titik yang mirip.
                </p>
            </div>
            <figure class="alur-visual">
                <figcaption>Ukuran kelompok lintasan, diurutkan dari yang terbesar, beserta waktu komputasi</figcaption>
                <div class="klaster-alur">
                    @foreach ($koridor as $kunci => $k)
                        @foreach ($metode as $m => $atur)
                            @php $uk = data_get($k, "embedding.{$m}.klaster", []); $tot = array_sum($uk) ?: 1; @endphp
                            <div class="klaster-baris">
                                <p><strong>{{ $k['nama'] }}</strong> <span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></p>
                                <p class="klaster-ket">{{ count($uk) }} kelompok, waktu komputasi {{ Angka::durasi(data_get($k, "embedding.{$m}.waktu_detik")) }}</p>
                                <div class="klaster-batang" role="img" aria-label="{{ count($uk) }} kelompok lintasan {{ $atur['nama'] }} di {{ $k['nama'] }}">
                                    @foreach ($uk as $j => $n)
                                        <span style="--w: var(--{{ $m === 'mds_dtw' ? 'mds' : 'fda' }}); width: {{ round($n / $tot * 100, 2) }}%; opacity: {{ max(0.3, 1 - $j * 0.08) }}" title="Kelompok {{ $j + 1 }}: {{ Angka::bulat($n) }} lintasan"></span>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </figure>
        </div>

        {{-- tahap 4 --}}
        <div class="alur-panel" role="tabpanel" id="alur-4" aria-labelledby="tab-alur-4" hidden>
            <div class="alur-teks">
                <h3>Pemodelan dan prediksi posisi kapal</h3>
                <p>
                    Setiap kelompok lintasan mendapat model Multi-Source Information Fusion Enhanced Network sendiri untuk tiap horizon.
                    Model membaca riwayat {{ Angka::bulat(($kerangka['panjang_sekuens'] ?? 6) * ($kerangka['interval_s'] ?? 60) / 60) }} menit terakhir,
                    lalu memprediksi seluruh posisi hingga horizon sekaligus.
                </p>
                <dl class="alur-angka">
                    <div><dt>Riwayat masukan</dt><dd>{{ Angka::bulat(($kerangka['panjang_sekuens'] ?? 6) * ($kerangka['interval_s'] ?? 60) / 60) }} menit</dd></div>
                    <div><dt>Horizon prediksi</dt><dd>{{ $daftarHorizon }} menit</dd></div>
                </dl>
            </div>
            <figure class="alur-visual">
                @if ($sketsa)
                    <figcaption>
                        Contoh satu jendela lintasan uji {{ $contoh['id'] }} di Selat Sunda,
                        {{ Carbon::parse($contoh['waktu'])->locale('id')->translatedFormat('j F Y, H.i') }} Coordinated Universal Time, horizon {{ $sketsa['h'] }}
                    </figcaption>
                    <svg viewBox="0 0 {{ $sketsa['lebar'] }} {{ $sketsa['tinggi'] }}" role="img" aria-label="Riwayat enam menit, lintasan aktual, dan prediksi kedua pendekatan untuk satu jendela lintasan uji">
                        <rect x="0" y="0" width="{{ $sketsa['lebar'] }}" height="{{ $sketsa['tinggi'] }}" rx="8" class="svg-latar"/>
                        <polyline points="{{ $sketsa['garis']['konteks'] }}" class="sk-konteks"/>
                        <polyline points="{{ $sketsa['garis']['asli'] }}" class="sk-asli"/>
                        <polyline points="{{ $sketsa['garis']['mds_dtw'] }}" class="sk-mds"/>
                        <polyline points="{{ $sketsa['garis']['fda_bfpca'] }}" class="sk-fda"/>
                        <circle cx="{{ $sketsa['awal'][0] }}" cy="{{ $sketsa['awal'][1] }}" r="5" class="sk-awal"/>
                        <line x1="16" x2="{{ 16 + $sketsa['batang']['px'] }}" y1="{{ $sketsa['tinggi'] - 16 }}" y2="{{ $sketsa['tinggi'] - 16 }}" class="sk-skala"/>
                        <text x="16" y="{{ $sketsa['tinggi'] - 22 }}" class="svg-teks">{{ Angka::bulat($sketsa['batang']['meter']) }} m</text>
                    </svg>
                    <div class="legenda">
                        <span class="kunci kunci-garis w-konteks">Riwayat masukan</span>
                        <span class="kunci kunci-garis w-asli">Lintasan aktual</span>
                        <span class="kunci kunci-putus w-mds_dtw">Prediksi {{ $metode['mds_dtw']['nama'] }}</span>
                        <span class="kunci kunci-titik w-fda_bfpca">Prediksi {{ $metode['fda_bfpca']['nama'] }}</span>
                    </div>
                @else
                    <p class="peta-kosong">Contoh jendela prediksi belum tersedia di hasil notebook.</p>
                @endif
            </figure>
        </div>

        {{-- tahap 5 --}}
        <div class="alur-panel" role="tabpanel" id="alur-5" aria-labelledby="tab-alur-5" hidden>
            <div class="alur-teks">
                <h3>Evaluasi prediksi dan analisis risiko tabrakan</h3>
                <p>
                    Kedua pendekatan diuji pada lintasan dan titik awal yang sama. Selisih galatnya diuji dengan uji Diebold-Mariano,
                    lalu posisi prediksi dipakai untuk menghitung Distance to Closest Point of Approach antarkapal.
                </p>
            </div>
            <figure class="alur-visual">
                <figcaption>Hasil evaluasi pada lintasan uji bersama, horizon {{ $utama }}</figcaption>
                <div class="gulir">
                <table class="tabel tabel-evaluasi">
                    <thead>
                    <tr>
                        <th scope="col">Ukuran dan pendekatan</th>
                        @foreach ($koridor as $k) <th scope="col" class="angka">{{ $k['nama'] }}</th> @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    <tr><th colspan="{{ 1 + count($koridor) }}" scope="rowgroup">Average Displacement Error</th></tr>
                    @foreach ($metode as $m => $atur)
                        <tr>
                            <th scope="row"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>
                            @foreach ($koridor as $k)
                                <td class="angka">{{ Angka::desimal(data_get($k, 'pasangan.'.($m === 'mds_dtw' ? 'ADE_mds' : 'ADE_fda')), 3) }} km</td>
                            @endforeach
                        </tr>
                    @endforeach
                    <tr><th colspan="{{ 1 + count($koridor) }}" scope="rowgroup">Uji Diebold-Mariano pada galat per lintasan</th></tr>
                    <tr>
                        <th scope="row">Nilai p dan kesimpulan pada taraf 5%</th>
                        @foreach ($koridor as $k)
                            <td class="angka">{{ $k['dm'] ? Angka::nilaiP($k['dm']['p']) : Angka::KOSONG }}<span class="sel-ket">{{ $k['dm'] ? ($k['dm']['signifikan'] ? 'berbeda nyata' : 'tidak berbeda nyata') : '' }}</span></td>
                        @endforeach
                    </tr>
                    <tr><th colspan="{{ 1 + count($koridor) }}" scope="rowgroup">Galat median Distance to Closest Point of Approach</th></tr>
                    @foreach ($metode as $m => $atur)
                        <tr>
                            <th scope="row"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>
                            @foreach ($koridor as $k)
                                <td class="angka">{{ Angka::desimal(data_get($k, "cpa.{$m}.galat_DCPA_median_m"), 1) }} m</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </figure>
        </div>
    </section>

    {{-- ================================================================ 6. hasil utama --}}
    <section class="bagian" aria-labelledby="judul-hasil">
        <p class="kicker">Hasil utama</p>
        <h2 id="judul-hasil">Galat prediksi kedua pendekatan menurut horizon</h2>
        <p>
            Average Displacement Error adalah rata-rata jarak antara posisi prediksi dan posisi aktual. Kedua grafik memakai lintasan uji
            bersama kapal bergerak, sehingga kedua pendekatan dibandingkan pada data yang sama.
        </p>
        <div class="kisi kisi-2 rata-atas">
            @foreach ($koridor as $kunci => $k)
                @php
                    $b = $k['pasangan'];
                    $fdaPersen = (float) data_get($b, 'fda_lebih_baik_persen', 0);
                    $unggulLintasan = $fdaPersen > 50 ? 'fda_bfpca' : 'mds_dtw';
                    $sebaranUtama = data_get($k, 'sebaran.utama');
                @endphp
                <article class="panel hasil-koridor">
                    <div class="panel-kepala">
                        <h3><span class="kunci" style="--w: {{ $k['warna'] }}">{{ $k['nama'] }}</span></h3>
                    </div>
                    <p class="grafik-judul-sumbu">Average Displacement Error (km) menurut horizon prediksi</p>
                    <div class="grafik grafik-hasil"><canvas id="grafik-hasil-{{ $kunci }}" role="img" aria-label="Average Displacement Error kedua pendekatan menurut horizon di {{ $k['nama'] }}"></canvas></div>
                    @if ($b)
                        <dl class="fakta hasil-fakta">
                            <dt>Lintasan yang lebih akurat dengan {{ $metode[$unggulLintasan]['nama'] }}</dt>
                            <dd>{{ Angka::persen($fdaPersen > 50 ? $fdaPersen : 100 - $fdaPersen, 1) }} dari {{ Angka::bulat($b['n_lintasan']) }}</dd>
                            <dt>Uji Diebold-Mariano, horizon {{ $utama }}</dt>
                            <dd>{{ $k['dm'] ? 'p '.Angka::nilaiP($k['dm']['p']).', '.($k['dm']['signifikan'] ? 'berbeda nyata' : 'tidak berbeda nyata') : Angka::KOSONG }}</dd>
                            @if ($sebaranUtama)
                                <dt>Kesetaraan data uji
                                    <x-info label="Tentang uji kesetaraan">Permutational Multivariate Analysis of Variance menguji pusat sebaran kedua data uji, sedangkan Permutational Multivariate Analysis of Dispersion menguji keragamannya.</x-info></dt>
                                <dd>{{ UjiStatistik::kesimpulanSebaran($sebaranUtama)[0] }}</dd>
                            @endif
                        </dl>
                    @else
                        <p class="peta-kosong">Hasil uji berpasangan belum tersedia untuk koridor ini.</p>
                    @endif
                </article>
            @endforeach
        </div>
        <p class="panel-kaki">
            Grafik dan tabel lengkap per horizon ada di halaman <a href="{{ route('perbandingan') }}">Perbandingan Metode</a>.
        </p>
    </section>

    {{-- ================================================================ 7. navigasi panel --}}
    <section class="bagian" aria-labelledby="judul-indeks">
        <p class="kicker">Navigasi</p>
        <h2 id="judul-indeks">Jelajahi seluruh panel</h2>
        <ol class="indeks">
            @foreach ($panel as $i => [$rute, $judul, $ket])
                <li>
                    <a href="{{ route($rute) }}">
                        <span class="indeks-no">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="indeks-judul">{{ $judul }}</span>
                        <span class="indeks-ket">{{ $ket }}</span>
                        <span class="indeks-panah" aria-hidden="true">
                            <svg class="ikon-haluan" viewBox="0 0 20 20" width="18" height="18" fill="none" aria-hidden="true">
                                <path d="M3 3.5L18 10L3 16.5L7 10L3 3.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="miter" />
                            </svg>
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
    </section>
@endsection

@include('komponen.pustaka-peta')
@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/landing.js')" defer></script>
@endpush
