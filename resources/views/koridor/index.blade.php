@extends('tata-letak.utama')

@section('judul', 'Koridor')

@php
    use App\Support\Angka;
    use App\Support\StatistikKoridor;

    // Istilah dalam teks hasil notebook (nama tahap, pola, alasan) ditampilkan dengan nama lengkap.
    $istilah = fn (?string $t) => $t === null ? null : preg_replace_callback(
        '/\b(AIS|MMSI|AtoN|EPIRB|UTC|COG|SOG|Navstatus|ROT|SMI|DTW)\b/',
        fn ($m) => [
            'AIS' => 'Automatic Identification System', 'MMSI' => 'Maritime Mobile Service Identity', 'AtoN' => 'Aid to Navigation',
            'EPIRB' => 'Emergency Position Indicating Radio Beacon', 'UTC' => 'Coordinated Universal Time', 'COG' => 'Course Over Ground',
            'SOG' => 'Speed Over Ground', 'Navstatus' => 'Navigation Status', 'ROT' => 'Rate of Turn', 'SMI' => 'Special Manoeuvre Indicator',
            'DTW' => 'Dynamic Time Warping',
        ][$m[1]],
        $t
    );
    $arah = fn (string $t) => strtr($t, [' LS' => ' Lintang Selatan', ' LU' => ' Lintang Utara', ' BT' => ' Bujur Timur', ' BB' => ' Bujur Barat']);

    $periode = data_get($meta, 'periode', []);
    $baris = [
        ['Titik Automatic Identification System di dalam batas koridor', fn ($k) => Angka::bulat(data_get($k, 'mentah.titik'))],
        ['Kapal unik menurut Maritime Mobile Service Identity', fn ($k) => Angka::bulat(data_get($k, 'mentah.mmsi'))],
        ['Kapal bertransponder Kelas A', fn ($k) => Angka::bulat(data_get($k, 'kelas_kapal.A'))],
        ['Kapal bertransponder Kelas B', fn ($k) => Angka::bulat(data_get($k, 'kelas_kapal.B'))],
        ['Rata-rata jeda pelaporan Kelas A', fn ($k) => Angka::desimal(data_get($k, 'jeda.A.rata_menit'), 1).' menit'],
        ['Rata-rata jeda pelaporan Kelas B', fn ($k) => Angka::desimal(data_get($k, 'jeda.B.rata_menit'), 1).' menit'],
        ['Titik diam (Speed Over Ground di bawah 0,5 knot)', fn ($k) => Angka::persen(data_get($k, 'sog.diam_persen'), 1)],
        ['Median Speed Over Ground saat bergerak', fn ($k) => Angka::desimal(data_get($k, 'sog.median_bergerak_kn'), 1).' knot'],
        ['Persentil 95 Speed Over Ground saat bergerak', fn ($k) => Angka::desimal(data_get($k, 'sog.p95_bergerak_kn'), 1).' knot'],
        ['Median rentang keberadaan kapal', fn ($k) => Angka::desimal(data_get($k, 'keberadaan.median_rentang_hari'), 2).' hari'],
        ['Kapal yang berada lebih dari 7 hari', fn ($k) => Angka::persen(data_get($k, 'keberadaan.lebih_7_hari_persen'), 1)],
        ['Keterarahan Course Over Ground saat bergerak (R)', fn ($k) => Angka::desimal(data_get($k, 'cog_aksial.bergerak.R'), 2)
            .', sumbu '.Angka::bulat(data_get($k, 'cog_aksial.bergerak.sumbu_deg')).'°'],
    ];
    $tahap = collect($koridor)->map(fn ($k) => collect(data_get($k, 'praproses', []))->keyBy('kunci'));
    $urutanTahap = $tahap->first()?->keys() ?? collect();
    $kunciAwal = array_key_first($koridor);
    // kelompok Navigation Status: warna netral bertingkat, tidak memakai warna koridor atau warna status risiko
    $warnaKelompok = ['Bergerak' => '#0f2740', 'Olah gerak terbatas' => '#5f7d99', 'Diam' => '#9fb3c8', 'Cadangan/tak terdefinisi' => '#c9d2dc'];
    $namaKelompok = ['Bergerak' => 'Bergerak', 'Olah gerak terbatas' => 'Olah gerak terbatas', 'Diam' => 'Diam', 'Cadangan/tak terdefinisi' => 'Cadangan atau tidak terdefinisi'];
    $tab = [
        'kelas' => 'Kelas transponder',
        'kapal' => 'Karakteristik kapal',
        'kualitas' => 'Kualitas dan kelengkapan data',
    ];
    // blok dan sel per koridor: disembunyikan saat koridor lain dipilih
    $blok = fn ($kunci) => 'data-koridor-blok="'.$kunci.'"'.($kunci !== $kunciAwal ? ' hidden' : '');
    $sel = fn ($kunci) => 'data-koridor-sel="'.$kunci.'"'.($kunci !== $kunciAwal ? ' hidden' : '');
@endphp

@section('isi')
    @php $konteks = config('konteks'); @endphp
    <header class="kepala-baris kepala-panel">
        <div class="kepala-halaman">
            <p class="kicker">Eksplorasi data Automatic Identification System</p>
            <h1>Karakteristik koridor perairan</h1>
            <p>
                {{ implode(' ', $konteks['alasan']['kalimat']) }}
                @if ($periode)
                    Data mencakup {{ \Illuminate\Support\Carbon::parse($periode['mulai'])->translatedFormat('j F Y') }}
                    sampai {{ \Illuminate\Support\Carbon::parse($periode['selesai'])->translatedFormat('j F Y') }}.
                @endif
            </p>
        </div>
        <div class="sakelar" role="group" aria-label="Koridor yang ditampilkan">
            @foreach ($koridor as $kunci => $k)
                <button type="button" data-koridor-pilih data-nilai="{{ $kunci }}" aria-pressed="{{ $kunci === $kunciAwal ? 'true' : 'false' }}">{{ $k['nama'] }}</button>
            @endforeach
            <button type="button" data-koridor-pilih data-nilai="dua" aria-pressed="false">Bandingkan keduanya</button>
        </div>
    </header>

    <nav class="navigasi-bagian" aria-label="Bagian halaman Koridor">
        <a href="#judul-peta">Peta lintasan</a>
        <a href="#judul-profil-perairan">Profil perairan</a>
        <a href="#judul-eksplorasi">Kelas, kapal, dan kualitas data</a>
        <a href="#judul-meteo">Faktor lingkungan</a>
        <a href="#judul-uji-sebaran">Kesetaraan data uji</a>
        <a href="#judul-data-ais">Data Explorer</a>
    </nav>

    {{-- ================================================================ 1. peta interaktif --}}
    <section class="bagian bagian-awal" aria-labelledby="judul-peta">
        <h2 id="judul-peta">Peta lintasan kapal</h2>
        <p>
            Peta menampilkan geografi koridor terpilih beserta sebaran lintasan kapal. Garis tipis adalah cuplikan 20 lintasan per
            kelompok hasil Multidimensional Scaling berbasis Dynamic Time Warping, sehingga alur pelayaran utama terlihat jelas.
        </p>
        <div class="bento peta-bento">
            <div class="panel span-8 panel-peta">
                <div class="peta peta-tinggi" id="peta-koridor" tabindex="0" role="application" aria-label="Peta koridor terpilih dengan cuplikan lintasan kapal"></div>
                <ul class="legenda legenda-peta" aria-label="Keterangan peta">
                    @foreach ($koridor as $kunci => $k)
                        <li {!! $sel($kunci) !!}><span class="kunci kunci-garis w-{{ $kunci }}">Cuplikan lintasan {{ $k['nama'] }}</span></li>
                    @endforeach
                    <li><span class="kunci kunci-putus" style="--w: var(--aksen)">Batas wilayah kajian</span></li>
                    <li><span class="kunci" style="--w: var(--aksen)">Pelabuhan</span></li>
                </ul>
                <p class="peta-keterangan">
                    Cuplikan ini menggambarkan sebaran alur, bukan kepadatan lalu lintas sebenarnya, karena jumlah lintasan per kelompok dibuat sama.
                    <x-info label="Tentang peta">Peta dasar bawaan adalah Esri World Ocean Base. OpenStreetMap dan garis pantai Natural Earth luring bisa dipilih di pojok kanan atas peta. Arahkan kursor ke peta untuk membaca koordinat.</x-info>
                </p>
            </div>
            <div class="span-4 tumpuk-koridor">
                @foreach ($koridor as $kunci => $k)
                    <div class="panel" {!! $blok($kunci) !!}>
                        <div class="panel-kepala">
                            <div>
                                <h3><span class="kunci w-{{ $kunci }}">{{ $k['nama'] }}</span></h3>
                                @if ($p = $konteks['koridor'][$kunci] ?? null)<p>{{ $p['regulasi_singkat'] }}</p>@endif
                            </div>
                        </div>
                        @if (data_get($k, 'bbox'))
                            <dl class="fakta fakta-susun">
                                <dt>Lintang</dt><dd>{{ $arah(Angka::lintang($k['bbox']['lat_min'])) }} sampai {{ $arah(Angka::lintang($k['bbox']['lat_max'])) }}</dd>
                                <dt>Bujur</dt><dd>{{ $arah(Angka::bujur($k['bbox']['lon_min'])) }} sampai {{ $arah(Angka::bujur($k['bbox']['lon_max'])) }}</dd>
                                <dt>Proyeksi untuk menghitung jarak</dt><dd>Universal Transverse Mercator, kode European Petroleum Survey Group (EPSG) {{ data_get($k, 'epsg_utm') }}</dd>
                                <dt>Garis potong</dt><dd>{{ data_get($k, 'garis_potong') ? 'Data di timur laut garis tidak dipakai' : 'Tidak ada' }}</dd>
                                <dt>Lintasan untuk pemodelan</dt><dd>{{ Angka::bulat(data_get($k, 'lintasan.untuk_model')) }}</dd>
                                <dt>Titik setelah interpolasi {{ Angka::bulat(data_get($meta, 'kerangka.interval_s', 60) / 60) }} menit</dt><dd>{{ Angka::bulat(data_get($k, 'lintasan.titik_interpolasi')) }}</dd>
                            </dl>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ================================================================ 2. profil perairan dan lalu lintas --}}
    <section class="bagian" aria-labelledby="judul-profil-perairan">
        <p class="kicker">Profil perairan</p>
        <h2 id="judul-profil-perairan">Geografi, lalu lintas, dan regulasi</h2>
        <p>Angka di bawah dihitung dari data penelitian, sedangkan uraian geografi dan regulasi berasal dari rujukan yang tercantum.</p>
        <div class="kisi-koridor">
            @foreach ($koridor as $kunci => $k)
                @php
                    $r = $k['ringkas'];
                    $p = $konteks['koridor'][$kunci] ?? null;
                @endphp
                <article class="panel profil-panel" {!! $blok($kunci) !!} aria-labelledby="profil-{{ $kunci }}">
                    <div class="panel-kepala">
                        <div>
                            <h3 id="profil-{{ $kunci }}"><span class="kunci w-{{ $kunci }}">{{ $k['nama'] }}</span></h3>
                            @if ($p)<p>{{ $p['regulasi_singkat'] }}</p>@endif
                        </div>
                    </div>

                    <dl class="statistik-eda" aria-label="Lalu lintas kapal {{ $k['nama'] }} selama periode pengamatan">
                        <div><dt>titik Automatic Identification System</dt><dd>{{ Angka::desimal($r['titik_juta'], 2) }} juta</dd></div>
                        <div><dt>kapal unik</dt><dd>{{ Angka::bulat($r['mmsi']) }}</dd></div>
                        <div><dt>median rentang keberadaan kapal</dt><dd>{{ Angka::desimal(data_get($k, 'keberadaan.median_rentang_hari'), 2) }} hari</dd></div>
                        <div><dt>kapal berada lebih dari 7 hari</dt><dd>{{ Angka::persen(data_get($k, 'keberadaan.lebih_7_hari_persen'), 1) }}</dd></div>
                    </dl>

                    @if ($p)
                        <div class="blok-profil">
                            @foreach ($p['blok'] as $judulBlok => $kalimat)
                                <div>
                                    <h4>{{ $judulBlok }}</h4>
                                    <p>{{ implode(' ', $kalimat) }}</p>
                                </div>
                            @endforeach

                            @if (! empty($p['tren']))
                                <div>
                                    <h4>{{ $p['tren']['judul'] }}</h4>
                                    <div class="gulir">
                                        <table class="tabel tabel-rapat">
                                            <thead><tr><th>Ukuran</th><th class="angka">2020</th><th class="angka">2024</th></tr></thead>
                                            <tbody>
                                            @foreach ($p['tren']['baris'] as [$label, $awal, $akhir])
                                                <tr><th>{{ $label }}</th><td class="angka">{{ $awal }}</td><td class="angka">{{ $akhir }}</td></tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    <p style="margin-top: 0.6rem">{{ implode(' ', $p['tren']['kalimat']) }}</p>
                                </div>
                            @endif
                        </div>
                        <p class="rujukan">Rujukan {{ implode(', ', $p['sumber']) }}.</p>
                    @endif
                </article>
            @endforeach
        </div>
    </section>

    {{-- ================================================================ 3. kelas, kapal, kualitas data (bertab) --}}
    <section class="bagian" aria-labelledby="judul-eksplorasi">
        <p class="kicker">Eksplorasi data</p>
        <h2 id="judul-eksplorasi">Kelas transponder, karakteristik kapal, dan kualitas data</h2>
        <p>Grafik mengikuti koridor terpilih. Pilih Bandingkan keduanya untuk melihat kedua koridor berdampingan dalam satu grafik.</p>

        <div class="tab-daftar" role="tablist" aria-label="Topik eksplorasi data" data-tab="koridor">
            @foreach ($tab as $idTab => $judul)
                <button type="button" role="tab" id="tab-{{ $idTab }}" aria-controls="panel-{{ $idTab }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? 0 : -1 }}">
                    <span class="tab-no">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>{{ $judul }}
                </button>
            @endforeach
        </div>

        {{-- ---------------------------------------------------- 1. kelas transponder --}}
        <div role="tabpanel" id="panel-kelas" aria-labelledby="tab-kelas" tabindex="0">
            <div class="bilah">
                <div class="bilah-visual">
                    <div class="panel">
                        <h3>Kapal menurut kelas transponder</h3>
                        <p>Kelas dihitung per kapal karena kelas transponder melekat pada kapal. Kapal yang tercatat di kedua kelas ditampilkan terpisah.
                            <x-info label="Tentang kelas transponder">International Convention for the Safety of Life at Sea mewajibkan Kelas A pada semua kapal penumpang. Kewajiban yang sama berlaku bagi kapal minimal 300 Gross Tonnage berute internasional. Kelas B umumnya dipakai kapal kecil, kapal ikan, dan kapal pelayaran lokal.</x-info></p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-kelas" role="img" aria-label="Komposisi kapal menurut kelas transponder"></canvas></div>
                    </div>
                    <div class="panel">
                        <h3>Titik laporan menurut kelas transponder</h3>
                        <p>Kelas A melapor jauh lebih sering dan berdaya pancar lebih kuat, sehingga porsi titiknya lebih besar daripada porsi kapalnya.</p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-kelas-titik" role="img" aria-label="Komposisi titik laporan menurut kelas transponder"></canvas></div>
                    </div>
                </div>
                <div class="bilah-kendali">
                    <div class="wawasan">
                        <p class="kicker">Identitas kapal ganda</p>
                        <div class="wawasan-deret">
                            @foreach ($koridor as $kunci => $k)
                                <div {!! $sel($kunci) !!}><p class="wawasan-angka" style="--w: {{ $k['warna'] }}">{{ Angka::bulat($k['ringkas']['mmsi_ganda']) }}</p><p class="kecil">{{ $k['nama'] }}</p></div>
                            @endforeach
                        </div>
                        <p>Maritime Mobile Service Identity (MMSI) yang muncul sebagai Kelas A dan Kelas B sekaligus bisa berarti nomornya dipakai bersama atau salah konfigurasi. Lintasannya perlu dipisahkan saat praproses.</p>
                    </div>
                    <dl class="fakta fakta-susun">
                        @foreach ($koridor as $kunci => $k)
                            <dt {!! $sel($kunci) !!}>{{ $k['nama'] }}, porsi kapal Kelas A dan Kelas B</dt>
                            <dd {!! $sel($kunci) !!}>{{ Angka::persen($k['ringkas']['kapal_a_persen'], 1) }} dan {{ Angka::persen($k['ringkas']['kapal_b_persen'], 1) }}</dd>
                            <dt {!! $sel($kunci) !!}>{{ $k['nama'] }}, rata-rata jeda lapor Kelas A dan Kelas B</dt>
                            <dd {!! $sel($kunci) !!}>{{ Angka::desimal(data_get($k, 'jeda.A.rata_menit'), 1) }} dan {{ Angka::desimal(data_get($k, 'jeda.B.rata_menit'), 1) }} menit</dd>
                            <dt {!! $sel($kunci) !!}>{{ $k['nama'] }}, identitas kapal diperiksa dan dibuang</dt>
                            <dd {!! $sel($kunci) !!}>{{ Angka::bulat(data_get($k, 'mmsi_diperiksa.jumlah')) }}</dd>
                        @endforeach
                    </dl>
                    <div class="kecil">
                        @foreach ($koridor as $kunci => $k)
                            @php $alasan = collect(data_get($k, 'mmsi_diperiksa.alasan', []))->map(fn ($n, $a) => $istilah(lcfirst($a)).' ('.$n.')')->values(); @endphp
                            <p {!! $sel($kunci) !!}>Di {{ $k['nama'] }}, alasannya {{ $alasan->count() > 1 ? $alasan->slice(0, -1)->implode(', ').' dan '.$alasan->last() : $alasan->first() }}.</p>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------------------------------------------------- 2. karakteristik kapal --}}
        <div role="tabpanel" id="panel-kapal" aria-labelledby="tab-kapal" tabindex="0" hidden>
            <div class="bilah">
                <div class="bilah-visual">
                    <div class="panel">
                        <h3>Distribusi Navigation Status</h3>
                        <p>Status bergerak mendominasi kedua koridor. Selat Madura mencatat lebih banyak status berlabuh jangkar dan tertambat, sejalan dengan keberadaan Pelabuhan Tanjung Perak dan Gresik.
                            <x-info label="Cara membaca grafik">Proporsi titik Kelas A per kode status navigasi menurut rekomendasi International Telecommunication Union Radiocommunication Sector M.1371. Kode diurutkan menurut kelompok status. Arahkan kursor ke batang untuk melihat nama lengkap kode.</x-info></p>
                        <div class="grafik grafik-tinggi"><canvas id="grafik-navstatus" role="img" aria-label="Proporsi titik per kode Navigation Status"></canvas></div>
                    </div>
                    <div class="panel">
                        <h3>Special Manoeuvre Indicator</h3>
                        <p>Hampir semua transponder hanya mengirim nilai bawaan. Kapal tetap bisa bermanuver, tetapi tidak wajib melaporkannya, sehingga variasi indikator ini sangat rendah.
                            <x-info label="Tentang grafik Special Manoeuvre Indicator">Komposisi kode pada titik yang mengirim nilai Special Manoeuvre Indicator.</x-info></p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-smi" role="img" aria-label="Komposisi kode Special Manoeuvre Indicator"></canvas></div>
                    </div>
                    <div class="panel">
                        <h3>Arah belok dari Rate of Turn</h3>
                        <p>Sebagian besar titik tidak sedang berbelok. Karena ketersediaannya rendah dan tidak boleh diturunkan dari Course Over Ground, Rate of Turn tidak dipakai dalam pemodelan.
                            <x-info label="Tentang grafik Rate of Turn">Hanya titik dengan nilai Rate of Turn tersedia. Indikator laju belok hanya wajib pada kapal berukuran minimal 50.000 Gross Tonnage.</x-info></p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-rot" role="img" aria-label="Komposisi arah belok dari Rate of Turn"></canvas></div>
                    </div>
                </div>
                <div class="bilah-kendali">
                    <div>
                        <h3>Kecepatan dan keberadaan kapal</h3>
                        <dl class="fakta fakta-susun" style="margin-top: 0.75rem">
                            @foreach ($koridor as $kunci => $k)
                                <dt {!! $sel($kunci) !!}>{{ $k['nama'] }}, titik diam (Speed Over Ground di bawah 0,5 knot)</dt>
                                <dd {!! $sel($kunci) !!}>{{ Angka::persen(data_get($k, 'sog.diam_persen'), 1) }}</dd>
                                <dt {!! $sel($kunci) !!}>{{ $k['nama'] }}, median Speed Over Ground saat bergerak</dt>
                                <dd {!! $sel($kunci) !!}>{{ Angka::desimal(data_get($k, 'sog.median_bergerak_kn'), 1) }} knot</dd>
                                <dt {!! $sel($kunci) !!}>{{ $k['nama'] }}, persentil 95 Speed Over Ground saat bergerak</dt>
                                <dd {!! $sel($kunci) !!}>{{ Angka::desimal(data_get($k, 'sog.p95_bergerak_kn'), 1) }} knot</dd>
                            @endforeach
                        </dl>
                    </div>
                    <div>
                        <h3>Kelompok status navigasi
                            <x-info label="Tentang kelompok status">Persentase titik yang mengirim Navigation Status, dikelompokkan menjadi bergerak, diam, olah gerak terbatas, serta cadangan atau tidak terdefinisi.</x-info></h3>
                        @foreach ($koridor as $kunci => $k)
                            <div {!! $sel($kunci) !!}>
                                <p class="kunci w-{{ $kunci }} kecil" style="font-weight: 600; margin-top: 0.75rem">{{ $k['nama'] }}</p>
                                <div class="menang-kalah" style="margin-top: 0.4rem; height: 1rem" role="img"
                                     aria-label="Komposisi kelompok Navigation Status {{ $k['nama'] }}: {{ collect($k['navstatus_kelompok'])->map(fn ($v, $g) => ($namaKelompok[$g] ?? $g).' '.Angka::persen($v, 1))->implode(', ') }}">
                                    @foreach ($k['navstatus_kelompok'] as $g => $v)
                                        <span style="width: {{ round($v, 2) }}%; background: {{ $warnaKelompok[$g] }}" title="{{ $namaKelompok[$g] ?? $g }}: {{ Angka::persen($v, 1) }}"></span>
                                    @endforeach
                                </div>
                                <dl class="fakta fakta-rapat" style="margin-top: 0.5rem">
                                    @foreach ($k['navstatus_kelompok'] as $g => $v)
                                        <dt><span class="kunci" style="--w: {{ $warnaKelompok[$g] }}">{{ $namaKelompok[$g] ?? $g }}</span></dt><dd>{{ Angka::persen($v, 1) }}</dd>
                                    @endforeach
                                </dl>
                            </div>
                        @endforeach
                    </div>
                    <div class="wawasan">
                        @foreach ($koridor as $kunci => $k)
                            <p {!! $sel($kunci) !!}>
                                Di <strong>{{ $k['nama'] }}</strong>, <span class="num">{{ Angka::persen($k['smi_persen'][0] ?? null, 1) }}</span> titik berisi Special Manoeuvre Indicator
                                "tidak tersedia". Olah gerak khusus hanya <span class="num">{{ Angka::persen($k['smi_persen'][2] ?? null, 2) }}</span>.
                            </p>
                        @endforeach
                        <p class="kecil">
                            Dihitung dari titik Kelas A, yaitu
                            @foreach ($koridor as $kunci => $k){{ Angka::bulat(data_get($k, 'navstatus.n')) }} titik di {{ $k['nama'] }}{{ $loop->last ? '.' : ($loop->remaining === 1 ? ' dan ' : ', ') }}@endforeach
                        </p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------------------------------------------------- 3. kualitas dan kelengkapan data --}}
        <div role="tabpanel" id="panel-kualitas" aria-labelledby="tab-kualitas" tabindex="0" hidden>
            <div class="bilah">
                <div class="bilah-visual">
                    <div class="panel">
                        <h3>Data kosong per variabel</h3>
                        <p>Variabel posisi dan waktu tercatat lengkap. Variabel kinematik hanya sedikit yang kosong, sedangkan Navigation Status, Rate of Turn, dan Special Manoeuvre Indicator kosong jauh lebih banyak.</p>
                        <div class="grafik"><canvas id="grafik-hilang" role="img" aria-label="Persentase data kosong per variabel"></canvas></div>
                    </div>
                    <div class="panel">
                        <h3>Pola data kosong</h3>
                        <p>Variabel dalam satu kelompok kosong pada titik yang sama. Artinya data hilang karena pesan tidak memuat kelompok informasi itu, bukan hilang acak per variabel.</p>
                        <div class="gulir">
                            <table class="tabel tabel-rapat">
                                <thead><tr><th>Pola</th>@foreach ($koridor as $kunci => $k)<th class="angka" {!! $sel($kunci) !!}><span class="kunci w-{{ $kunci }}">{{ $k['nama'] }}</span></th>@endforeach</tr></thead>
                                <tbody>
                                @foreach (collect(data_get($koridor[$kunciAwal], 'pola_hilang', []))->pluck('pola') as $pola)
                                    <tr>
                                        <th>{{ $istilah($pola) }}</th>
                                        @foreach ($koridor as $kunci => $k)
                                            @php $n = data_get(collect(data_get($k, 'pola_hilang', []))->firstWhere('pola', $pola), 'titik'); @endphp
                                            <td class="angka" {!! $sel($kunci) !!}>{{ Angka::persen($n !== null && data_get($k, 'mentah.titik') ? $n / $k['mentah']['titik'] * 100 : null, 2) }} <span class="redup">({{ Angka::bulat($n) }})</span></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="panel">
                        <h3>Nilai Course Over Ground</h3>
                        <p>Nilai 0° dan 360° sebagian besar muncul saat kapal diam, karena arah gerak tidak bisa ditentukan bila posisi tidak berubah.
                            <x-info label="Tentang nilai Course Over Ground">Nilai di atas 360° berarti data tidak tersedia. Saat praproses, nilai 360° diubah menjadi 0° karena keduanya menunjuk arah utara, dan nilai di luar rentang diisi dengan interpolasi.</x-info></p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-cog" role="img" aria-label="Komposisi nilai Course Over Ground"></canvas></div>
                    </div>
                </div>
                <div class="bilah-kendali">
                    <div>
                        <h3>Praproses
                            <x-info label="Tentang praproses">Panjang batang menunjukkan porsi titik yang tersisa dibanding data mentah koridor.</x-info></h3>
                        <p style="margin: 0.25rem 0 0.75rem">Jumlah titik yang tersisa setelah tiap tahap pembersihan.</p>
                        @foreach ($koridor as $kunci => $k)
                            <div class="praproses" {!! $sel($kunci) !!}>
                                <p class="kunci w-{{ $kunci }} kecil" style="font-weight: 600">{{ $k['nama'] }}</p>
                                @foreach ($urutanTahap as $kt)
                                    @php $titik = data_get($tahap[$kunci], "{$kt}.titik"); $awal = data_get($k, 'mentah.titik') ?: 1; @endphp
                                    @continue(! $titik)
                                    <div>
                                        <div class="kecil praproses-label"><span>{{ $istilah(data_get($tahap[$kunci], "{$kt}.tahap")) }}</span><span class="angka">{{ Angka::bulat($titik) }}</span></div>
                                        <div class="bar-baris" style="grid-template-columns: minmax(0, 1fr); margin-top: 0.25rem"><span class="bar-jalur"><span class="bar-isi" style="--w: {{ $k['warna'] }}; width: {{ round($titik / $awal * 100, 1) }}%"></span></span></div>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    <div class="wawasan" style="--w: var(--tinta-redup)">
                        <p class="kicker">Navigation Status, Rate of Turn, dan Special Manoeuvre Indicator kosong</p>
                        <div class="wawasan-deret">
                            @foreach ($koridor as $kunci => $k)
                                <div {!! $sel($kunci) !!}><p class="wawasan-angka" style="--w: {{ $k['warna'] }}">{{ Angka::persen($k['ringkas']['tanpa_nav_persen'], 1) }}</p><p class="kecil">{{ $k['nama'] }}</p></div>
                            @endforeach
                        </div>
                        @foreach ($koridor as $kunci => $k)
                            <p {!! $sel($kunci) !!}>
                                <strong>{{ $k['nama'] }}</strong> memiliki <span class="num">{{ Angka::bulat($k['ringkas']['tanpa_nav_titik']) }}</span> titik tanpa ketiga variabel itu.
                                Jumlah ini terdiri atas <span class="num">{{ Angka::bulat(data_get($k, 'kelas_titik.B')) }}</span> titik Kelas B dan
                                <span class="num">{{ Angka::bulat(data_get($k, 'kelas_titik.Tidak diketahui')) }}</span> titik berkelas tidak diketahui.
                            </p>
                        @endforeach
                        <p>Transponder Kelas B memang tidak mengirim ketiga variabel itu, jadi sebagian besar data kosong ini bersifat struktural, bukan galat perekaman.
                            <x-info label="Tentang kelas tidak diketahui">Titik berkelas tidak diketahui juga kosong pada seluruh variabel kinematiknya.</x-info></p>
                    </div>
                    <dl class="fakta fakta-susun">
                        @foreach ($koridor as $kunci => $k)
                            <dt {!! $sel($kunci) !!}>{{ $k['nama'] }}, heading, Course Over Ground, dan Speed Over Ground kosong</dt><dd {!! $sel($kunci) !!}>{{ Angka::persen(data_get($k, 'hilang_persen.COG'), 2) }}</dd>
                            <dt {!! $sel($kunci) !!}>{{ $k['nama'] }}, Course Over Ground sah setelah dibersihkan</dt><dd {!! $sel($kunci) !!}>{{ Angka::persen(data_get($k, 'cog_komposisi_bersih_persen.sah'), 1) }}</dd>
                        @endforeach
                    </dl>
                </div>
            </div>
        </div>
    </section>

    {{-- ================================================================ 4. faktor lingkungan --}}
    <section class="bagian" aria-labelledby="judul-meteo">
        <p class="kicker">Faktor lingkungan</p>
        <h2 id="judul-meteo">Kecepatan kapal terhadap arus, angin, dan gelombang</h2>
        <p>
            Data pergerakan kapal dipadukan dengan data oseanografi dan meteorologi pada lokasi dan waktu terdekat. Grafik membandingkan
            median kecepatan kapal bergerak pada enam kelas besar faktor, dipisah menurut arah faktor terhadap haluan kapal.
            <x-info label="Tentang arah faktor">Searah berarti selisih arah faktor dan haluan kapal sampai 45°. Berlawanan berarti di atas 135°. Sisanya disebut menyamping. Kelas besar faktor dibagi berdasarkan kuantil.</x-info>
        </p>
        <div class="kendali-baris" style="margin-bottom: 1rem">
            <div class="sakelar" role="group" aria-label="Faktor lingkungan">
                <button type="button" data-meteo-faktor="arus" aria-pressed="true">Arus</button>
                <button type="button" data-meteo-faktor="angin" aria-pressed="false">Angin</button>
                <button type="button" data-meteo-faktor="gelombang" aria-pressed="false">Gelombang</button>
            </div>
            <ul class="legenda legenda-arah" aria-label="Keterangan garis">
                <li><span class="kunci kunci-garis" style="--w: #0f2740">Searah</span></li>
                <li><span class="kunci kunci-putus" style="--w: #8796a8">Menyamping</span></li>
                <li><span class="kunci kunci-titik" style="--w: #b5603a">Berlawanan</span></li>
            </ul>
        </div>
        <div class="kisi-koridor">
            @foreach ($koridor as $kunci => $k)
                <div class="panel" {!! $blok($kunci) !!}>
                    <h3><span class="kunci w-{{ $kunci }}">{{ $k['nama'] }}</span></h3>
                    <div class="grafik"><canvas id="grafik-meteo-{{ $kunci }}" role="img" aria-label="Median Speed Over Ground menurut kelas besar faktor lingkungan dan arah relatif kapal, {{ $k['nama'] }}"></canvas></div>
                </div>
            @endforeach
        </div>
        <p class="panel-kaki">Data lingkungan berasal dari {{ $istilah(data_get($meta, 'sumber_meteo')) }}.</p>
    </section>

    {{-- ================================================================ 5. uji tahap 1 --}}
    <section class="bagian" aria-labelledby="judul-uji-sebaran">
        <p class="kicker">Uji statistik tahap 1</p>
        <h2 id="judul-uji-sebaran">Kesetaraan data uji kedua pendekatan</h2>
        <p>
            Tiap pendekatan membagi lintasan 80/10/10 menurut kelompoknya sendiri, sehingga subset ujinya bisa berbeda.
            Permutational Multivariate Analysis of Variance (PERMANOVA) menguji apakah pusat sebaran kedua subset bergeser.
            Permutational Multivariate Analysis of Dispersion (PERMDISP) menguji apakah keragamannya sama.
        </p>
        <div class="kisi-koridor">
            @foreach ($koridor as $kunci => $k)
                <div class="kisi-koridor-isi" {!! $blok($kunci) !!}>
                    @include('komponen.uji-sebaran', ['kunci' => $kunci, 'nama' => $k['nama'], 'uji' => $ujiSebaran[$kunci] ?? [], 'lengkap' => true])
                </div>
            @endforeach
        </div>
        <p class="panel-kaki">
            Bila kedua uji tidak bermakna, perbedaan galat model dapat dibandingkan secara adil.
            <x-info label="Cara membaca pasangan uji">Uji pusat sebaran yang bermakna tanpa uji keragaman berarti pusat sebaran bergeser. Bila uji keragaman ikut bermakna, perbedaan keragaman turut berperan. Uji ini dipakai karena uji Kolmogorov-Smirnov mensyaratkan data saling bebas, sedangkan titik dalam satu lintasan saling berkaitan.</x-info>
        </p>
    </section>

    {{-- ================================================================ 6. Data Explorer --}}
    @php
        $ais = $dataAis;
        $awalAis = data_get($ais, 'meta.semua.waktu_min');
        $akhirAis = data_get($ais, 'meta.semua.waktu_max');
        $tglAis = fn ($t) => $t ? \Illuminate\Support\Carbon::createFromTimestampUTC($t)->format('Y-m-d') : null;
        $namaKoridor = collect($koridor)->map(fn ($k) => $k['nama'])->all();
        $desimalAis = fn ($v, $d) => $v === null ? Angka::KOSONG : Angka::desimal($v, $d);
    @endphp
    <section class="bagian bagian-data-ais" aria-labelledby="judul-data-ais" id="data-ais">
        <p class="kicker">Informasi dataset</p>
        <h2 id="judul-data-ais">Data Explorer Automatic Identification System</h2>
        <p>
            Tabel memuat rekaman kedua koridor yang sudah dibersihkan, dipecah per perjalanan, dan diinterpolasi tiap 1 menit.
            Inilah dataset yang dipakai pemodelan. Filter di bawah tidak bergantung pada pilihan koridor di atas.
        </p>

        @if ($ais)
            <div class="data-ais" data-ais data-url="{{ route('koridor.data-ais') }}">
                <dl class="ais-ringkas" aria-live="polite">
                    <div><dt>Rekaman</dt><dd data-ais-rekaman>{{ Angka::bulat($ais['rekaman']) }}</dd></div>
                    <div><dt>Kapal unik</dt><dd data-ais-kapal>{{ Angka::bulat($ais['kapal']) }}</dd></div>
                    <div><dt>Lintasan</dt><dd data-ais-lintasan>{{ Angka::bulat($ais['lintasan']) }}</dd></div>
                    <div><dt>Koridor dianalisis</dt><dd data-ais-koridor>{{ $ais['koridor'] }}</dd></div>
                </dl>

                <form class="ais-kendali" data-ais-form role="search" aria-label="Saring data Automatic Identification System">
                    <label class="ais-cari">
                        <span>Cari Maritime Mobile Service Identity atau identitas lintasan</span>
                        <input type="search" name="q" inputmode="numeric" autocomplete="off" placeholder="Minimal 3 angka, contoh 525001125" maxlength="20">
                    </label>
                    <div class="ais-kolom">
                        <span>Koridor</span>
                        <div class="sakelar sakelar-kecil" role="group" aria-label="Filter koridor">
                            <button type="button" data-ais-koridor="semua" aria-pressed="true">Semua</button>
                            @foreach ($namaKoridor as $kunci => $nama)
                                <button type="button" data-ais-koridor="{{ $kunci }}" aria-pressed="false">{{ $nama }}</button>
                            @endforeach
                        </div>
                    </div>
                    <label class="ais-tanggal">
                        <span>Dari tanggal</span>
                        <input type="date" name="mulai" min="{{ $tglAis($awalAis) }}" max="{{ $tglAis($akhirAis) }}">
                    </label>
                    <label class="ais-tanggal">
                        <span>Sampai tanggal</span>
                        <input type="date" name="selesai" min="{{ $tglAis($awalAis) }}" max="{{ $tglAis($akhirAis) }}">
                    </label>
                    <button type="reset" class="tombol tombol-garis tombol-kecil" data-ais-reset>Reset filter</button>
                </form>

                <div class="ais-bingkai" data-ais-bingkai tabindex="0" aria-label="Tabel rekaman Automatic Identification System, bisa digulir">
                    <table class="tabel tabel-ais">
                        <caption class="tersembunyi-visual">Rekaman Automatic Identification System terinterpolasi 1 menit</caption>
                        <thead>
                        <tr>
                            <th scope="col">Koridor</th><th scope="col">Maritime Mobile Service Identity</th><th scope="col">Identitas lintasan</th>
                            <th scope="col">Waktu (Coordinated Universal Time)</th>
                            <th scope="col" class="angka">Lintang (°)</th><th scope="col" class="angka">Bujur (°)</th>
                            <th scope="col" class="angka">Speed Over Ground (knot)</th><th scope="col" class="angka">Course Over Ground (°)</th>
                        </tr>
                        </thead>
                        <tbody data-ais-isi>
                        @foreach ($ais['baris'] as $r)
                            <tr>
                                <td>{{ $namaKoridor[$r['koridor']] ?? $r['koridor'] }}</td>
                                <td class="num">{{ $r['mmsi'] }}</td>
                                <td class="num">{{ $r['lintasan'] }}</td>
                                <td class="num">{{ $r['waktu'] }}</td>
                                <td class="angka">{{ $desimalAis($r['lat'], 5) }}</td>
                                <td class="angka">{{ $desimalAis($r['lon'], 5) }}</td>
                                <td class="angka">{{ $desimalAis($r['sog'], 1) }}</td>
                                <td class="angka">{{ $desimalAis($r['cog'], 1) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="ais-kaki">
                    <p data-ais-info aria-live="polite">
                        Menampilkan rekaman 1 sampai {{ Angka::bulat(count($ais['baris'])) }} dari {{ Angka::bulat($ais['rekaman']) }}.
                    </p>
                    <nav class="ais-halaman" aria-label="Halaman tabel data">
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-ais-ke="pertama" disabled>Pertama</button>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-ais-ke="sebelum" disabled>Sebelumnya</button>
                        <span data-ais-posisi>Halaman 1 dari {{ Angka::bulat($ais['halaman_total']) }}</span>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-ais-ke="berikut" @disabled($ais['halaman_total'] <= 1)>Berikutnya</button>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-ais-ke="terakhir" @disabled($ais['halaman_total'] <= 1)>Terakhir</button>
                    </nav>
                    <button type="button" class="tombol-teks" data-ais-perluas aria-expanded="false">Lihat seluruh data</button>
                </div>
                <p class="panel-kaki">
                    Rekaman dibaca bertahap per halaman, sehingga tabel tetap ringan meski memuat jutaan titik.
                    <x-info label="Tentang identitas lintasan">Satu kapal bisa memiliki beberapa lintasan. Identitas lintasan terdiri atas nomor Maritime Mobile Service Identity dan nomor urut perjalanan, misalnya 525001125_30.</x-info>
                </p>
            </div>
        @else
            <div class="kosong">
                <h3>Basis data Automatic Identification System belum disiapkan</h3>
                <p>Jalankan <code>notebook/ekspor_data_ais.py</code> untuk menyalin data pemodelan ke basis data dashboard.</p>
            </div>
        @endif

        {{-- statistik lengkap kedua koridor, kolom mengikuti pilihan koridor di atas --}}
        <details class="rincian ais-statistik">
            <summary id="judul-profil">Statistik lengkap data koridor</summary>
            <div class="rincian-isi">
                <div class="gulir">
                    <table class="tabel">
                        <thead>
                        <tr>
                            <th>Ukuran</th>
                            @foreach ($koridor as $kunci => $k)
                                <th class="angka" {!! $sel($kunci) !!}><span class="kunci w-{{ $kunci }}">{{ $k['nama'] }}</span></th>
                            @endforeach
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($baris as [$label, $nilai])
                            <tr>
                                <th>{{ $label }}</th>
                                @foreach ($koridor as $kunci => $k)
                                    <td class="angka" {!! $sel($kunci) !!}>{{ $nilai($k) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        <tr>
                            <th>Titik asli pada lintasan pemodelan</th>
                            @foreach ($koridor as $kunci => $k) <td class="angka" {!! $sel($kunci) !!}>@angka(data_get($k, 'lintasan.titik_asli'))</td> @endforeach
                        </tr>
                        <tr>
                            <th>Speed Over Ground tidak sah yang diperbaiki atau dibuang</th>
                            @foreach ($koridor as $kunci => $k) <td class="angka" {!! $sel($kunci) !!}>@angka(data_get($k, 'sog_diperbaiki.tidak_sah'))</td> @endforeach
                        </tr>
                        </tbody>
                    </table>
                </div>
                <p class="panel-kaki">
                    Interpolasi posisi memakai Hermite kubik dengan pembatas Fritsch-Carlson. Speed Over Ground dan Course Over Ground memakai
                    Piecewise Cubic Hermite Interpolating Polynomial.
                </p>
            </div>
        </details>
    </section>
@endsection

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/koridor.css')">
@endpush

@include('komponen.pustaka-peta')
@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/koridor.js')" defer></script>
    <script src="@aset('js/halaman/data-ais.js')" defer></script>
@endpush
