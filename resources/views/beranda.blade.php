@extends('tata-letak.utama')

@section('judul', 'Ringkasan')
@section('kaki_tanpa_masuk', '1')

@php
    use App\Support\Angka;
    use App\Support\UjiStatistik;

    $metode = config('msife.metode');
    $kerangka = $meta['kerangka'] ?? [];
    $adaPasangan = collect($ringkasan)->contains(fn ($r) => filled(data_get($r, 'pasangan.strata.bergerak')));
    $adaHorizon = collect($ringkasan)->contains(fn ($r) => collect($r['uji_horizon'])->contains(fn ($u) => filled($u)));
    $rentang = fn ($ci, $d = 3) => is_array($ci) && count($ci) === 2 ? Angka::desimal($ci[0], $d).' s.d. '.Angka::desimal($ci[1], $d) : Angka::KOSONG;
    $kunciAwal = array_key_first($ringkasan);
@endphp

@section('isi')
    <header class="kepala-baris kepala-laut">
        <div class="kepala-halaman">
            <p class="kicker">Ringkasan hasil horizon {{ $utama }}</p>
            <h1>Hasil uji berpasangan kedua pendekatan</h1>
            <p>
                MDS-DTW dan FDA-BFPCA diuji pada lintasan uji dan titik awal prediksi yang sama. Galat yang dipakai adalah ADE,
                yaitu jarak rata-rata posisi prediksi ke posisi asli sepanjang horizon saat kapal bergerak.
                Signifikansinya diuji dalam dua tahap, yaitu PERMANOVA dengan PERMDISP lalu Diebold-Mariano.
            </p>
        </div>
        <div class="sakelar" role="group" aria-label="Tampilan koridor">
            @foreach ($ringkasan as $kunci => $r)
                <button type="button" data-tampil-koridor data-nilai="{{ $kunci }}" aria-pressed="{{ $kunci === $kunciAwal ? 'true' : 'false' }}">{{ $r['nama'] }}</button>
            @endforeach
            <button type="button" data-tampil-koridor data-nilai="dua" aria-pressed="false">Side-by-Side</button>
        </div>
    </header>

    {{-- ================================================================ KPI --}}
    <section class="bagian" aria-labelledby="judul-kpi" style="border-top: 0; margin-top: 2.25rem; padding-top: 0">
        <h2 id="judul-kpi" class="tersembunyi-visual">Angka utama</h2>
        @if ($adaPasangan)
            @foreach ($ringkasan as $kunci => $r)
                @php
                    $b = data_get($r, 'pasangan.strata.bergerak');
                    $cv = data_get($r, 'uji.fda_bfpca.metrik.bergerak.cv.ADE_km');
                    $fdaPersen = data_get($b, 'fda_lebih_baik_persen');
                    $fdaUnggul = is_numeric($fdaPersen) && $fdaPersen > 50;
                @endphp
                <div class="kpi-blok" data-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif style="margin-top: 1.5rem">
                    <p class="kunci w-{{ $kunci }}" style="font-weight: 600; margin-bottom: 0.9rem">{{ $r['nama'] }}</p>
                    @if ($b)
                        <div class="kpi-deret">
                            <div class="kpi">
                                <p class="kpi-label"><span class="kunci w-fda_bfpca">ADE {{ $utama }} FDA-BFPCA</span></p>
                                <p class="kpi-angka">{{ Angka::desimal($b['ADE_fda'], 3) }}<small>km</small></p>
                                <p class="kpi-ket">kapal bergerak, {{ Angka::bulat($b['n_lintasan']) }} lintasan uji bersama</p>
                            </div>
                            <div class="kpi">
                                <p class="kpi-label"><span class="kunci w-mds_dtw">ADE {{ $utama }} MDS-DTW</span></p>
                                <p class="kpi-angka">{{ Angka::desimal($b['ADE_mds'], 3) }}<small>km</small></p>
                                <p class="kpi-ket">jendela dan titik awal identik</p>
                            </div>
                            <div class="kpi">
                                <p class="kpi-label">Keunggulan per lintasan</p>
                                <p class="kpi-angka">{{ Angka::persen($fdaUnggul ? $fdaPersen : 100 - $fdaPersen, 1) }}</p>
                                <p class="kpi-ket">dari {{ Angka::bulat($b['n_lintasan']) }} lintasan, galat {{ $fdaUnggul ? 'FDA-BFPCA' : 'MDS-DTW' }} lebih kecil</p>
                            </div>
                            <div class="kpi">
                                <p class="kpi-label"><span class="kunci w-cv">Acuan kecepatan tetap</span></p>
                                <p class="kpi-angka">{{ Angka::desimal($cv, 3) }}<small>km</small></p>
                                <p class="kpi-ket">ekstrapolasi tanpa model, jendela uji FDA-BFPCA</p>
                            </div>
                        </div>
                    @else
                        <p class="redup">Uji berpasangan {{ $utama }} belum tersedia untuk koridor ini.</p>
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

    {{-- ================================================================ uji tahap 1: PERMANOVA dan PERMDISP --}}
    <section class="bagian" aria-labelledby="judul-uji-sebaran">
        <p class="kicker">Uji statistik tahap 1</p>
        <h2 id="judul-uji-sebaran">Kesetaraan data uji</h2>
        <p>
            PERMANOVA memeriksa pergeseran pusat sebaran lintasan uji. PERMDISP memeriksa kesamaan dispersinya.
            Keduanya membandingkan subset uji MDS-DTW dan FDA-BFPCA di tiap selat pada taraf α 0,05.
        </p>
        <div class="kisi kisi-2 rata-atas">
            @foreach ($ringkasan as $kunci => $r)
                @include('komponen.uji-sebaran', ['kunci' => $kunci, 'nama' => $r['nama'], 'uji' => $r['uji_statistik']])
            @endforeach
        </div>
        <p class="panel-kaki"><a href="{{ route('koridor') }}#judul-uji-sebaran" class="panah">Rincian uji di halaman Koridor </a></p>
    </section>

    {{-- ================================================================ bento: grafik + temuan --}}
    @if ($adaPasangan || $adaHorizon)
        <section class="bento" style="margin-top: 2.5rem" aria-label="Galat menurut horizon dan temuan uji berpasangan">
            <div class="panel span-7">
                <h3>Galat menurut horizon (ADE)</h3>
                <p>ADE kapal bergerak pada data uji tiap pendekatan, horizon {{ collect($kerangka['horizon_menit'] ?? config('msife.horizon_menit'))->map(fn ($m) => Angka::bulat($m))->implode(', ') }} menit. Klik legenda untuk menyembunyikan seri.</p>
                <div class="grafik grafik-tinggi"><canvas id="grafik-horizon" role="img"
                    aria-label="ADE kapal bergerak MDS-DTW, FDA-BFPCA, dan kecepatan tetap menurut horizon prediksi"></canvas></div>
            </div>

            <div class="span-5" style="min-width: 0">
                @foreach ($ringkasan as $kunci => $r)
                    @php
                        $b = data_get($r, 'pasangan.strata.bergerak');
                        $s = data_get($r, 'pasangan.strata.semua');
                        $cv = data_get($r, 'uji.fda_bfpca.metrik.bergerak.cv.ADE_km');
                        $dm = UjiStatistik::dm($r['uji_statistik'], $utama);
                        $aturDm = UjiStatistik::aturanDm($r['uji_statistik']);
                        $namaDm = fn ($m) => $m === 'fda_bfpca' ? 'FDA-BFPCA' : 'MDS-DTW';
                        $fdaPersen = (float) data_get($b, 'fda_lebih_baik_persen', 0);
                        $rataFda = $b && $b['ADE_fda'] < $b['ADE_mds'];
                        $maks = $b ? max($b['ADE_fda'], $b['ADE_mds'], (float) $cv, 0.0001) * 1.08 : 1;
                    @endphp
                    <div class="panel panel-rona" data-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif style="margin-bottom: 1.5rem">
                        <h3 class="kunci w-{{ $kunci }}">{{ $r['nama'] }} <span class="tanda tanda-netral" style="margin-left: 0.4rem">{{ $utama }}</span></h3>
                        @if ($b)
                            <ul class="temuan" style="margin-top: 1rem">
                                <li>
                                    <span class="temuan-ikon" style="--w: var(--{{ $rataFda ? 'fda' : 'mds' }})">Ø</span>
                                    <div>
                                        <p class="temuan-judul">{{ $rataFda ? 'FDA-BFPCA' : 'MDS-DTW' }} unggul pada rata-rata galat</p>
                                        <p class="temuan-ket"><span class="num">{{ Angka::desimal($rataFda ? $b['ADE_fda'] : $b['ADE_mds'], 3) }} km</span> vs <span class="num">{{ Angka::desimal($rataFda ? $b['ADE_mds'] : $b['ADE_fda'], 3) }} km</span></p>
                                    </div>
                                </li>
                                <li>
                                    <span class="temuan-ikon" style="--w: var(--{{ $fdaPersen > 50 ? 'fda' : 'mds' }})">%</span>
                                    <div>
                                        <p class="temuan-judul">{{ $fdaPersen > 50 ? 'FDA-BFPCA' : 'MDS-DTW' }} unggul di sebagian besar lintasan</p>
                                        <p class="temuan-ket">{{ Angka::persen($fdaPersen > 50 ? $fdaPersen : 100 - $fdaPersen, 1) }} dari {{ Angka::bulat($b['n_lintasan']) }} lintasan</p>
                                    </div>
                                </li>
                                <li>
                                    <span class="temuan-ikon" style="--w: var(--{{ $dm && $dm['signifikan'] ? 'aksen' : 'tinta-samar' }})">DM</span>
                                    <div>
                                        @if ($dm)
                                            <p class="temuan-judul">
                                                {{ $dm['signifikan'] ? $namaDm($dm['unggul']).' lebih akurat secara signifikan' : 'Selisih galat tidak signifikan' }}
                                                <span class="tanda {{ $dm['signifikan'] ? 'tanda-signifikan' : 'tanda-tidak' }}" style="margin-left: 0.3rem">{{ $dm['signifikan'] ? 'Signifikan' : 'Tidak signifikan' }}</span>
                                            </p>
                                            <p class="temuan-ket">
                                                Uji Diebold-Mariano <span class="num">DM = {{ Angka::desimal($dm['statistik'], 4) }}</span>, <span class="num">p = {{ Angka::nilaiP($dm['p']) }}</span>.
                                                {{ $dm['signifikan'] ? '' : 'Galat '.$namaDm($dm['unggul']).' lebih rendah, tetapi belum bermakna pada α 0,05.' }}
                                                {{ $rataFda !== ($fdaPersen > 50) ? 'Rata-rata galat dan mayoritas lintasan menunjuk arah yang berbeda.' : '' }}
                                            </p>
                                        @else
                                            <p class="temuan-judul">Uji Diebold-Mariano belum tersedia</p>
                                            <p class="temuan-ket">Notebook belum menguji horizon {{ $utama }} untuk koridor ini.</p>
                                        @endif
                                    </div>
                                </li>
                            </ul>

                            <div class="bar-banding" style="margin-top: 1.1rem" aria-label="Perbandingan ADE">
                                @foreach ([['fda_bfpca', 'FDA-BFPCA', $b['ADE_fda']], ['mds_dtw', 'MDS-DTW', $b['ADE_mds']], ['cv', 'Kec. tetap', $cv]] as [$w, $nama, $v])
                                    <div class="bar-baris">
                                        <span class="kunci w-{{ $w }}">{{ $nama }}</span>
                                        <span class="bar-jalur"><span class="bar-isi" style="--w: var(--{{ $w === 'fda_bfpca' ? 'fda' : ($w === 'mds_dtw' ? 'mds' : 'cv') }}); width: {{ is_numeric($v) ? round($v / $maks * 100, 1) : 0 }}%"></span></span>
                                        <span class="angka">{{ Angka::desimal($v, 3) }}</span>
                                    </div>
                                @endforeach
                            </div>

                            <div style="margin-top: 1.1rem">
                                <div class="menang-kalah" role="img" aria-label="Persentase lintasan yang dimenangkan tiap pendekatan">
                                    <span style="width: {{ round($fdaPersen, 2) }}%; background: var(--fda)"></span>
                                    <span style="width: {{ round(100 - $fdaPersen, 2) }}%; background: var(--mds)"></span>
                                </div>
                                <div class="menang-kalah-ket">
                                    <span>FDA-BFPCA {{ Angka::persen($fdaPersen, 1) }}</span>
                                    <span>MDS-DTW {{ Angka::persen(100 - $fdaPersen, 1) }}</span>
                                </div>
                            </div>

                            <details class="rincian" style="margin-top: 1.25rem">
                                <summary>Detail Uji Statistik</summary>
                                <div class="rincian-isi">
                                    <dl class="fakta">
                                        <dt>Jendela bergerak</dt><dd>{{ Angka::bulat($b['n_jendela']) }}</dd>
                                        <dt>Lintasan uji bersama</dt><dd>{{ Angka::bulat($b['n_lintasan']) }}</dd>
                                        @if ($dm)
                                            <dt>Statistik Diebold-Mariano</dt><dd>{{ Angka::desimal($dm['statistik'], 4) }}</dd>
                                            <dt>p Diebold-Mariano</dt><dd>{{ Angka::nilaiP($dm['p']) }}</dd>
                                            <dt>Pengaturan uji DM, {{ $aturDm['sisi'] }}</dt><dd>{{ $aturDm['hln'] ? 'HLN, ' : '' }}h = {{ $aturDm['h'] }}</dd>
                                        @endif
                                        <dt>CI 95% selisih ADE (FDA − MDS)</dt><dd>{{ $rentang(data_get($b, 'ci95_selisih_ADE_km')) }} km</dd>
                                        <dt>Median selisih ADE per lintasan</dt><dd>{{ Angka::desimal(data_get($b, 'median_selisih_ADE'), 4) }} km</dd>
                                        <dt>FDE FDA-BFPCA / MDS-DTW</dt><dd>{{ Angka::desimal(data_get($b, 'FDE_fda'), 3) }} / {{ Angka::desimal(data_get($b, 'FDE_mds'), 3) }} km</dd>
                                        @if ($s)
                                            <dt>ADE FDA-BFPCA / MDS-DTW, semua jendela</dt><dd>{{ Angka::desimal($s['ADE_fda'], 3) }} / {{ Angka::desimal($s['ADE_mds'], 3) }} km</dd>
                                        @endif
                                        @if ($cv !== null)
                                            <dt>Kecepatan tetap (jendela uji FDA-BFPCA)</dt><dd>{{ Angka::desimal($cv, 3) }} km</dd>
                                        @endif
                                    </dl>
                                    <p class="panel-kaki">
                                        CI dihitung dengan bootstrap per lintasan. Selisih negatif berarti FDA-BFPCA lebih akurat.
                                        Statistik DM positif berarti galat MDS-DTW lebih besar.
                                    </p>
                                </div>
                            </details>
                        @else
                            <p class="redup" style="margin-top: 0.75rem">Uji berpasangan {{ $utama }} belum tersedia untuk koridor ini.</p>
                        @endif
                    </div>
                @endforeach
                <p class="kecil"><a href="{{ route('perbandingan') }}" class="panah">Rincian perbandingan per horizon </a></p>
            </div>
        </section>
    @endif

    {{-- ================================================================ dua koridor --}}
    <section class="bagian" aria-labelledby="judul-koridor">
        <p class="kicker">Wilayah studi</p>
        <h2 id="judul-koridor">Dua koridor</h2>
        <p>Kotak putus-putus biru menandai batas wilayah studi. Garis pantai dari Natural Earth 10m, sama dengan gambar di notebook.</p>

        <div class="kisi kisi-2">
            @foreach ($ringkasan as $kunci => $r)
                <div class="panel">
                    <h3 class="kunci w-{{ $kunci }}">{{ $r['nama'] }}</h3>
                    <div class="peta peta-kecil" data-peta-kecil="{{ $kunci }}" role="img" aria-label="Peta batas koridor {{ $r['nama'] }}" style="margin-top: 1rem"></div>
                    <dl class="fakta" style="margin-top: 1rem">
                        <dt>Titik AIS di dalam batas koridor</dt><dd>@angka(data_get($r, 'mentah.titik'))</dd>
                        <dt>Kapal (MMSI unik)</dt><dd>@angka(data_get($r, 'mentah.mmsi'))</dd>
                        <dt>Lintasan untuk pemodelan</dt><dd>@angka(data_get($r, 'lintasan.untuk_model'))</dd>
                        <dt>Titik setelah interpolasi {{ data_get($r, 'lintasan.interval_s', 60) }} detik</dt><dd>@angka(data_get($r, 'lintasan.titik_interpolasi'))</dd>
                        @foreach ($metode as $km => $m)
                            <dt>Klaster {{ $m['nama'] }}</dt><dd>@angka(data_get($r, "embedding.{$km}.n_klaster") ?? data_get($r, "embedding.{$km}.akhir.n_klaster"))</dd>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>
        <p class="panel-kaki"><a href="{{ route('koridor') }}" class="panah">Karakteristik data tiap koridor </a></p>
    </section>

    {{-- ================================================================ waktu embedding --}}
    <section class="bagian" aria-labelledby="judul-waktu">
        <p class="kicker">Biaya komputasi</p>
        <h2 id="judul-waktu">Waktu embedding</h2>
        <p>
            MDS-DTW harus menghitung jarak DTW untuk setiap pasangan lintasan. FDA-BFPCA cukup memuluskan tiap lintasan
            dengan B-spline lalu menghitung komponen utama fungsional.
        </p>
        <div class="bento">
            <div class="panel span-7">
                <div class="grafik grafik-pendek"><canvas id="grafik-waktu" role="img"
                    aria-label="Waktu komputasi embedding MDS-DTW dan FDA-BFPCA per koridor, skala logaritmik"></canvas></div>
                <p class="panel-kaki">Skala logaritmik. Waktu MDS-DTW adalah waktu perhitungan DTW di notebook, belum termasuk langkah MDS.</p>
            </div>
            <div class="span-5">
                <div class="gulir">
                    <table class="tabel">
                        <thead><tr><th>Koridor</th><th class="angka">MDS-DTW</th><th class="angka">FDA-BFPCA</th><th class="angka">Rasio</th></tr></thead>
                        <tbody>
                        @foreach ($ringkasan as $kunci => $r)
                            @php
                                $tm = data_get($r, 'embedding.mds_dtw.waktu_detik');
                                $tf = data_get($r, 'embedding.fda_bfpca.waktu_detik');
                            @endphp
                            <tr>
                                <th>{{ $r['nama'] }}</th>
                                <td class="angka">{{ Angka::durasi($tm) }}</td>
                                <td class="angka">{{ Angka::durasi($tf) }}</td>
                                <td class="angka">{{ $tm && $tf ? Angka::bulat($tm / $tf).' kali' : Angka::KOSONG }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    {{-- ================================================================ prediksi --}}
    <section class="bagian bagian-inferensi" aria-labelledby="judul-prediksi">
        <p class="kicker">Inferensi</p>
        <h2 id="judul-prediksi">Prediksi dengan model terlatih</h2>
        <p>Model hasil notebook digunakan untuk memprediksi data AIS baru tanpa pelatihan ulang.</p>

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
                                            <span class="model-isi">{{ $aktif->labelHorizon() }}, {{ $aktif->jumlah_klaster }} klaster</span>
                                            @if ($aktif->contoh) <span class="model-status">Contoh sintetis</span> @endif
                                        @else
                                            <span class="redup">Belum ada</span>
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
                        <p class="redup">Jalankan prediksi untuk melihat hasil terbaru di sini.</p>
                        <a class="panah" href="{{ route('prediksi.index') }}">Buka panel Prediksi</a>
                    </div>
                @else
                    <div class="gulir" style="margin-top: 1rem">
                        <table class="tabel tabel-model">
                            <thead><tr><th scope="col">Data</th>@foreach ($metode as $m)<th scope="col" class="angka">ADE {{ $m['nama'] }}</th>@endforeach</tr></thead>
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

@include('komponen.pustaka-peta')

@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/beranda.js')" defer></script>
@endpush
