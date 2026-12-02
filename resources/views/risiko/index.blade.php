@extends('tata-letak.utama')

@section('judul', 'Risiko tabrakan')
@section('deskripsi', 'Analisis risiko tabrakan kapal dengan Distance to Closest Point of Approach dan Time to Closest Point of Approach dari prediksi posisi kapal di Selat Sunda dan Selat Madura.')

@php
    use App\Support\Angka;

    $kunciAwal = array_key_first($koridor);
    $metodeAwal = array_key_first($metode);
    $ambangTeks = Angka::bulat($ambang).' m';
    $persenAtauKosong = fn ($v) => is_numeric($v) ? Angka::persen($v * 100, 1) : Angka::KOSONG;
    $barisBanding = [
        ['Pasangan kapal dinilai', 'n_pasangan', fn ($v) => Angka::bulat($v), null],
        ['Pasangan saling mendekat', 'n_pasangan_mendekat', fn ($v) => Angka::bulat($v), null],
        ['Galat Distance to Closest Point of Approach, rata-rata (m)', 'galat_DCPA_mean_m', fn ($v) => Angka::desimal($v, 1), 'kecil'],
        ['Galat Distance to Closest Point of Approach, median (m)', 'galat_DCPA_median_m', fn ($v) => Angka::desimal($v, 1), 'kecil'],
        ['Galat Time to Closest Point of Approach, rata-rata bila titik terdekat terjadi dalam horizon (detik)', 'galat_TCPA_mean_s_dalam_horizon', fn ($v) => Angka::desimal($v, 1), 'kecil'],
        ['Korelasi Distance to Closest Point of Approach prediksi dan aktual', 'korelasi_DCPA', fn ($v) => Angka::desimal($v, 3), 'besar'],
        ['Presisi peringatan', 'presisi_risiko', $persenAtauKosong, 'besar'],
        ['Recall peringatan', 'recall_risiko', $persenAtauKosong, 'besar'],
    ];
    $radiusTeks = fn ($k) => Angka::desimal(data_get($k, 'bersama.radius_km', 5), 0).' km';
@endphp

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/risiko.css')">
@endpush

@section('isi')
    <header class="kepala-baris kepala-panel">
        <div class="kepala-halaman">
            <p class="kicker">Penerapan prediksi posisi, horizon {{ $utama }}</p>
            <h1>Risiko tabrakan kapal</h1>
            <p>
                Prediksi posisi dari model Multi-Source Information Fusion Enhanced Network (MSIFE) dipakai untuk memperkirakan
                seberapa dekat dua kapal akan berpapasan. Distance to Closest Point of Approach (DCPA) adalah jarak terdekat kedua
                kapal di masa depan. Time to Closest Point of Approach (TCPA) adalah waktu menuju jarak terdekat itu.
                Pasangan kapal disebut berisiko bila Distance to Closest Point of Approach di bawah {{ $ambangTeks }}.
            </p>
        </div>
    </header>

    {{-- ================================================================ filter koridor dan metode --}}
    <div class="panggung-horizon" role="group" aria-label="Filter panel risiko tabrakan">
        <div class="saring-baris">
            <span class="label-kecil">Koridor</span>
            <div class="sakelar sakelar-kecil" role="group" aria-label="Pilih koridor">
                @foreach ($koridor as $kunci => $k)
                    <button type="button" data-risiko-koridor data-nilai="{{ $kunci }}" aria-pressed="{{ $kunci === $kunciAwal ? 'true' : 'false' }}">{{ $k['nama'] }}</button>
                @endforeach
            </div>
            <span class="label-kecil">Pendekatan prediksi</span>
            <div class="sakelar sakelar-kecil sakelar-bungkus" role="group" aria-label="Pilih pendekatan prediksi">
                @foreach ($metode as $m => $atur)
                    <button type="button" data-risiko-metode data-nilai="{{ $m }}" aria-pressed="{{ $m === $metodeAwal ? 'true' : 'false' }}"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></button>
                @endforeach
            </div>
        </div>
        <p class="kecil" aria-live="polite" id="risiko-keterangan">Semua peta, grafik, dan tabel di bawah mengikuti koridor dan pendekatan terpilih.</p>
    </div>

    {{-- ================================================================ 1. ringkasan indikator --}}
    <section class="risiko-ringkas" aria-labelledby="judul-indikator">
        <h2 id="judul-indikator" class="tersembunyi-visual">Ringkasan indikator risiko tabrakan</h2>
        @foreach ($koridor as $kunci => $k)
            @foreach ($metode as $m => $atur)
                @php
                    $c = data_get($k, "bersama.{$m}");
                    $berisiko = is_array($c) ? (int) ($c['risiko_TP'] ?? 0) + (int) ($c['risiko_FN'] ?? 0) : null;
                @endphp
                <div class="kpi-deret" data-risiko-blok="{{ $kunci }}-{{ $m }}" @if ($kunci !== $kunciAwal || $m !== $metodeAwal) hidden @endif>
                    @if ($c)
                        <div class="kpi">
                            <p class="kpi-label">Pasangan kapal dinilai
                                <x-info label="Tentang pasangan kapal">Pasangan kapal yang aktif pada waktu acuan yang sama dan berjarak paling jauh {{ $radiusTeks($k) }}. Pasangan saling mendekat adalah pasangan yang titik terdekatnya masih akan terjadi.</x-info></p>
                            <p class="kpi-angka">{{ Angka::bulat($c['n_pasangan']) }}</p>
                            <p class="kpi-ket">{{ Angka::bulat($c['n_pasangan_mendekat'] ?? null) }} di antaranya saling mendekat</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Pasangan berisiko
                                <x-info label="Tentang pasangan berisiko">Pasangan yang Distance to Closest Point of Approach menurut lintasan aktual di bawah {{ $ambangTeks }}.</x-info></p>
                            <p class="kpi-angka">{{ Angka::bulat($berisiko) }}</p>
                            <p class="kpi-ket">{{ Angka::bulat($c['risiko_TP'] ?? null) }} di antaranya terdeteksi oleh prediksi pendekatan terpilih</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Galat Distance to Closest Point of Approach, median
                                <x-info label="Tentang galat jarak terdekat">Selisih jarak terdekat hasil prediksi terhadap jarak terdekat dari lintasan aktual. Median dipakai karena tidak terpengaruh segelintir pasangan bergalat sangat besar.</x-info></p>
                            <p class="kpi-angka">{{ Angka::desimal($c['galat_DCPA_median_m'] ?? null, 1) }}<small>m</small></p>
                            <p class="kpi-ket">rata-rata <span class="num">{{ Angka::desimal($c['galat_DCPA_mean_m'] ?? null, 1) }} m</span></p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Galat Time to Closest Point of Approach, rata-rata</p>
                            <p class="kpi-angka">{{ Angka::desimal($c['galat_TCPA_mean_s_dalam_horizon'] ?? null, 0) }}<small>detik</small></p>
                            <p class="kpi-ket">untuk pasangan yang titik terdekatnya terjadi dalam {{ $utama }}</p>
                        </div>
                    @else
                        <p>Hasil Closest Point of Approach pada lintasan uji bersama belum tersedia untuk koridor ini.</p>
                    @endif
                </div>
            @endforeach
        @endforeach
    </section>

    {{-- ================================================================ 2. peta pasangan kapal dan titik pendekatan terdekat --}}
    <section class="bento risiko-utama" aria-label="Skenario pasangan kapal">
        <div class="panel span-8">
            <div class="panel-kepala">
                <div>
                    <h3>Peta posisi dan lintasan pasangan kapal</h3>
                    <p>Lintasan aktual dan hasil prediksi Kapal A dan Kapal B sejak waktu acuan yang sama. Putar simulasi untuk melihat kedua kapal bergerak.</p>
                </div>
                <label class="pilih-skenario">
                    <span class="tersembunyi-visual">Pilih skenario</span>
                    <select id="risiko-skenario" aria-label="Pilih skenario pasangan kapal"></select>
                </label>
            </div>

            <div class="peta peta-risiko" id="peta-risiko" tabindex="0" role="application" aria-label="Peta lintasan Kapal A dan Kapal B, titik pendekatan terdekat, dan posisi kapal pada waktu simulasi"></div>
            <p class="risiko-peta-kosong" id="peta-risiko-kosong" hidden>Skenario pasangan kapal belum tersedia untuk koridor ini.</p>

            <div class="legenda risiko-legenda">
                <span class="kunci-kapal" style="--k: var(--kapal-a)"><svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M3 3.5L18 10L3 16.5L7 10L3 3.5Z"/></svg>Kapal A</span>
                <span class="kunci-kapal" style="--k: var(--kapal-b)"><svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M3 3.5L18 10L3 16.5L7 10L3 3.5Z"/></svg>Kapal B</span>
                <span class="kunci kunci-garis kunci-tipis" style="--w: var(--tinta-redup)">Riwayat sebelum waktu acuan</span>
                <span class="kunci kunci-garis" style="--w: var(--tinta-redup)">Lintasan aktual</span>
                <span class="kunci kunci-putus" style="--w: var(--tinta-redup)" id="legenda-prediksi">Prediksi</span>
                <span class="kunci kunci-cincin" style="--w: var(--asli)">Closest Point of Approach aktual</span>
                <span class="kunci" style="--w: var(--cpa)">Closest Point of Approach prediksi</span>
            </div>

            <div class="pemutar-cpa" role="group" aria-label="Kontrol simulasi pergerakan kapal">
                <button type="button" class="tombol tombol-ikon" id="risiko-putar" aria-label="Putar simulasi">
                    <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M4 2.5 L13 8 L4 13.5 Z" fill="currentColor"/></svg>
                </button>
                <label class="tersembunyi-visual" for="risiko-waktu">Waktu simulasi</label>
                <input type="range" id="risiko-waktu" min="0" max="600" step="5" value="0" aria-valuetext="0 detik">
                <output id="risiko-waktu-teks" for="risiko-waktu">0,0 menit</output>
            </div>
            <p class="panel-kaki">
                <span id="risiko-dasar-peta">Penempatan peta mengikuti koordinat Automatic Identification System Kapal A.</span>
                <x-info label="Tentang penempatan peta">Posisi skenario disimpan notebook dalam meter relatif terhadap titik tengah kedua kapal. Peta menempatkannya memakai koordinat Kapal A pada awal jendela prediksi, sehingga bentuk lintasan dan jarak antarkapal tidak berubah. Panah kapal menunjukkan arah gerak menurut prediksi, lingkaran berongga menunjukkan posisi aktual pada waktu yang sama.</x-info>
            </p>
        </div>

        <div class="panel span-4 risiko-info">
            <h3>Identitas pasangan kapal</h3>
            <dl class="fakta" style="margin-top: 0.75rem">
                <dt>Kapal A, Maritime Mobile Service Identity</dt><dd id="kapal-a-mmsi">{{ Angka::KOSONG }}</dd>
                <dt>Kapal B, Maritime Mobile Service Identity</dt><dd id="kapal-b-mmsi">{{ Angka::KOSONG }}</dd>
                <dt>Klaster Kapal A dan Kapal B</dt><dd id="kapal-klaster">{{ Angka::KOSONG }}</dd>
                <dt class="lebar">Waktu pengamatan</dt><dd class="lebar" id="kapal-waktu">{{ Angka::KOSONG }}</dd>
                <dt>Horizon prediksi</dt><dd id="kapal-horizon">{{ $utama }}</dd>
                <dt>Jarak awal kedua kapal</dt><dd id="kapal-jarak-awal">{{ Angka::KOSONG }}</dd>
                <dt class="lebar">Posisi titik tengah</dt><dd class="lebar" id="kapal-lokasi">{{ Angka::KOSONG }}</dd>
            </dl>

            <h3 class="risiko-subjudul">Titik pendekatan terdekat</h3>
            <dl class="fakta" style="margin-top: 0.75rem">
                <dt>Distance to Closest Point of Approach, aktual</dt><dd id="cpa-dcpa-asli">{{ Angka::KOSONG }}</dd>
                <dt>Distance to Closest Point of Approach, prediksi</dt><dd id="cpa-dcpa-pred">{{ Angka::KOSONG }}</dd>
                <dt>Time to Closest Point of Approach, aktual</dt><dd id="cpa-tcpa-asli">{{ Angka::KOSONG }}</dd>
                <dt>Time to Closest Point of Approach, prediksi</dt><dd id="cpa-tcpa-pred">{{ Angka::KOSONG }}</dd>
                <dt>Galat jarak dan waktu</dt><dd id="cpa-galat">{{ Angka::KOSONG }}</dd>
                <dt class="lebar">Jarak antarkapal saat ini</dt><dd class="lebar" id="cpa-jarak-kini">{{ Angka::KOSONG }}</dd>
            </dl>

            <div class="status-risiko">
                <p class="label-kecil">Klasifikasi kondisi risiko</p>
                <p><span id="status-asli">{{ Angka::KOSONG }}</span> <span class="kecil">menurut lintasan aktual</span></p>
                <p><span id="status-pred">{{ Angka::KOSONG }}</span> <span class="kecil" id="status-pred-ket">menurut prediksi</span></p>
            </div>
            <p class="panel-kaki">
                Berisiko bila Distance to Closest Point of Approach di bawah {{ $ambangTeks }}. Galat yang kecil berarti prediksi dapat diandalkan untuk peringatan dini.
            </p>
        </div>

        <div class="panel span-12">
            <div class="panel-kepala">
                <div>
                    <h3>Perubahan jarak antarkapal</h3>
                    <p>Titik terendah tiap kurva adalah Distance to Closest Point of Approach. Posisinya pada sumbu waktu adalah Time to Closest Point of Approach. Arahkan kursor ke grafik untuk menggeser waktu simulasi.</p>
                </div>
            </div>
            <svg id="grafik-jarak" class="grafik-jarak" viewBox="0 0 960 260" role="img" aria-label="Jarak antarkapal menurut waktu untuk lintasan aktual dan kedua prediksi"></svg>
            <p class="risiko-baca" id="grafik-jarak-baca" aria-live="polite"></p>
            <div class="legenda" style="margin-top: 0.6rem">
                <span class="kunci kunci-garis w-asli">Lintasan aktual</span>
                @foreach ($metode as $m => $atur)
                    <span class="kunci {{ $m === 'fda_bfpca' ? 'kunci-titik' : 'kunci-putus' }} w-{{ $m }}">Prediksi {{ $atur['nama'] }}</span>
                @endforeach
                <span class="kunci kunci-putus" style="--w: var(--galat)">Ambang risiko {{ $ambangTeks }}</span>
            </div>
        </div>
    </section>

    {{-- ================================================================ 3. klasifikasi tingkat risiko --}}
    <section class="bagian" aria-labelledby="judul-klasifikasi">
        <p class="kicker">Klasifikasi</p>
        <h2 id="judul-klasifikasi">Klasifikasi risiko dan ketepatan peringatan</h2>
        <p>
            Tiap pasangan dikelompokkan dengan membandingkan status risiko dari lintasan aktual dan dari prediksi.
            Peringatan benar terjadi bila keduanya sama-sama berisiko. Peringatan palsu muncul bila hanya prediksi yang berisiko,
            sedangkan peringatan terlewat terjadi bila hanya lintasan aktual yang berisiko.
        </p>
        @foreach ($koridor as $kunci => $k)
            <div class="kisi kisi-2 rata-atas" data-risiko-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif>
                <div class="panel">
                    <h3>Matriks peringatan {{ $k['nama'] }}</h3>
                    <p>Lintasan uji bersama, horizon {{ $utama }}, dengan radius pasangan {{ $radiusTeks($k) }}.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-metode">
                            <thead><tr><th>Kategori</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
                            <tbody>
                            @foreach ([['Peringatan benar', 'risiko_TP'], ['Peringatan palsu', 'risiko_FP'], ['Peringatan terlewat', 'risiko_FN'], ['Aman, tanpa peringatan', 'risiko_TN']] as [$label, $kolom])
                                <tr><th>{{ $label }}</th>@foreach ($metode as $m => $atur)<td class="angka">{{ Angka::bulat(data_get($k, "bersama.{$m}.{$kolom}")) }}</td>@endforeach</tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="panel">
                    <h3>Klasifikasi tiap skenario</h3>
                    <p>Distance to Closest Point of Approach pasangan contoh menurut lintasan aktual dan tiap prediksi.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-metode">
                            <thead><tr><th>Skenario</th><th class="angka">Lintasan aktual</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
                            <tbody>
                            @forelse (data_get($k, 'skenario.skenario', []) as $i => $s)
                                @php $status = fn ($v) => is_numeric($v) && $v < $ambang; @endphp
                                <tr>
                                    <th>{{ $i + 1 }}{{ $s['dari_notebook'] ? ', pilihan notebook' : '' }}</th>
                                    <td class="angka"><span class="{{ $status(data_get($s, 'cpa.asli.dcpa_m')) ? 'teks-risiko' : '' }}">{{ Angka::bulat(data_get($s, 'cpa.asli.dcpa_m')) }} m</span></td>
                                    @foreach ($metode as $m => $atur)
                                        <td class="angka"><span class="{{ $status(data_get($s, "cpa.{$m}.dcpa_m")) ? 'teks-risiko' : '' }}">{{ Angka::bulat(data_get($s, "cpa.{$m}.dcpa_m")) }} m</span></td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="{{ 2 + count($metode) }}">Skenario belum tersedia.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki">
                        Angka merah menandai jarak terdekat di bawah {{ $ambangTeks }}, yaitu berisiko.
                        <x-info label="Mengapa skenario dan matriks bisa berbeda">Skenario diambil dari semua waktu acuan, sedangkan matriks peringatan memakai 500 waktu acuan acak. Karena itu skenario berisiko bisa muncul walau matriksnya nol.</x-info>
                    </p>
                </div>
            </div>
        @endforeach
    </section>

    {{-- ================================================================ 4. perbandingan kedua pendekatan --}}
    <section class="bagian" aria-labelledby="judul-banding-cpa">
        <p class="kicker">Perbandingan</p>
        <h2 id="judul-banding-cpa">Kedua pendekatan pengelompokan pada analisis risiko</h2>
        <p>
            Kedua pendekatan bekerja dalam kerangka Improved Density Clustering with Mapping and Spatial Accessibility dan
            Multi-Source Information Fusion Enhanced Network (IDCMSA-MSIFE). Tabel kiri menilai keduanya pada lintasan uji dan waktu acuan
            yang sama, sehingga dapat dibandingkan langsung. Angka tebal menandai hasil yang lebih baik.
        </p>
        @foreach ($koridor as $kunci => $k)
            <div class="kisi kisi-2 rata-atas" data-risiko-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif>
                <div class="panel">
                    <h3>Lintasan uji bersama {{ $k['nama'] }}</h3>
                    <div class="gulir" style="margin-top: 0.75rem">
                        <table class="tabel tabel-rapat tabel-metode">
                            <thead><tr><th>Ukuran</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
                            <tbody>
                            @foreach ($barisBanding as [$label, $kolom, $f, $arah])
                                @php
                                    $nilai = collect($metode)->keys()->mapWithKeys(fn ($m) => [$m => data_get($k, "bersama.{$m}.{$kolom}")]);
                                    $angka = $nilai->filter(fn ($v) => is_numeric($v));
                                    $terbaik = $arah && $angka->count() === count($metode) && $angka->unique()->count() > 1
                                        ? ($arah === 'kecil' ? $angka->sort()->keys()->first() : $angka->sortDesc()->keys()->first()) : null;
                                @endphp
                                <tr>
                                    <th>{{ $label }}</th>
                                    @foreach ($metode as $m => $atur)
                                        <td class="angka {{ $terbaik === $m ? 'unggul' : '' }}">{{ $f($nilai[$m]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="panel">
                    <h3>Seluruh subset uji tiap pendekatan</h3>
                    <p>Tiap pendekatan dinilai pada subset ujinya sendiri dengan radius {{ Angka::desimal(data_get($k, 'subset.mds_dtw.jarak_maks_km', 3), 0) }} km. Jumlah pasangannya berbeda, jadi angka ini bukan perbandingan setara.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-metode">
                            <thead><tr><th>Ukuran</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
                            <tbody>
                            @foreach (array_slice($barisBanding, 0, 4) as [$label, $kolom, $f])
                                <tr><th>{{ $label }}</th>@foreach ($metode as $m => $atur)<td class="angka">{{ $f(data_get($k, "subset.{$m}.{$kolom}")) }}</td>@endforeach</tr>
                            @endforeach
                            <tr><th>Peringatan benar dan terlewat</th>@foreach ($metode as $m => $atur)<td class="angka">{{ Angka::bulat(data_get($k, "subset.{$m}.risiko_TP")) }} dan {{ Angka::bulat(data_get($k, "subset.{$m}.risiko_FN")) }}</td>@endforeach</tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
        <p class="panel-kaki">Seluruh angka Closest Point of Approach dan skenario berasal dari hasil perhitungan di notebook penelitian.</p>
    </section>
@endsection

@include('komponen.pustaka-peta')
@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/risiko.js')" defer></script>
@endpush
