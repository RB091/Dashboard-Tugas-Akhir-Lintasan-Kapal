@extends('tata-letak.utama')

@section('judul', 'Risiko tabrakan')
@section('deskripsi', 'Analisis risiko tabrakan kapal (DCPA dan TCPA) dari prediksi lintasan MDS-DTW dan FDA-BFPCA di Selat Sunda dan Selat Madura.')

@php
    use App\Support\Angka;

    $kunciAwal = array_key_first($koridor);
    $metodeAwal = array_key_first($metode);
    $ambangTeks = Angka::bulat($ambang).' m';
    $persenAtauKosong = fn ($v) => is_numeric($v) ? Angka::persen($v * 100, 1) : Angka::KOSONG;
    $barisBanding = [
        ['Pasangan kapal dinilai', 'n_pasangan', fn ($v) => Angka::bulat($v), null],
        ['Pasangan saling mendekat', 'n_pasangan_mendekat', fn ($v) => Angka::bulat($v), null],
        ['Galat DCPA rata-rata (m)', 'galat_DCPA_mean_m', fn ($v) => Angka::desimal($v, 1), 'kecil'],
        ['Galat DCPA median (m)', 'galat_DCPA_median_m', fn ($v) => Angka::desimal($v, 1), 'kecil'],
        ['Galat TCPA rata-rata, CPA di dalam horizon (detik)', 'galat_TCPA_mean_s_dalam_horizon', fn ($v) => Angka::desimal($v, 1), 'kecil'],
        ['Korelasi DCPA prediksi dan asli', 'korelasi_DCPA', fn ($v) => Angka::desimal($v, 3), 'besar'],
        ['Presisi peringatan', 'presisi_risiko', $persenAtauKosong, 'besar'],
        ['Recall peringatan', 'recall_risiko', $persenAtauKosong, 'besar'],
    ];
@endphp

@section('isi')
    {{-- simbol kapal (diturunkan dari ikon kapal tampak depan yang diberikan), dipakai ulang di adegan dan legenda --}}
    <svg class="tersembunyi-visual" aria-hidden="true" focusable="false">
        <symbol id="ikon-kapal" viewBox="0 0 64 64">
            <rect x="21" y="4" width="1.8" height="7.6" rx="0.4"/>
            <path d="M24.5 11.8 L25.8 7.4 H29 V6.4 H38.4 V7.4 H39.2 L40.4 11.8 Z"/>
            <path d="M19.4 11.8 H45 L48.4 17 H15.8 Z"/>
            <path d="M17.6 17 H46.6 L49.4 31.5 H15 Z"/>
            <rect x="20.8" y="19.2" width="22.4" height="4" rx="1.3" style="fill: var(--kapal-detail, #0b2034)"/>
            <rect x="25.2" y="19.2" width="1.2" height="4" />
            <rect x="37.6" y="19.2" width="1.2" height="4" />
            <path d="M32 26.2 C38 26.6 47 30.5 53.5 34.6 C55.6 36 55.6 38.5 54.2 40.4 L44 55.6 C41.5 58.6 36.5 59.6 32 59.6 C27.5 59.6 22.5 58.6 20 55.6 L9.8 40.4 C8.4 38.5 8.4 36 10.5 34.6 C17 30.5 26 26.6 32 26.2 Z"/>
            <g fill="none" style="stroke: var(--kapal-detail, #0b2034)" stroke-width="1" stroke-linecap="round">
                <path d="M22 13.6 H43"/>
                <path d="M32 27.2 V58.4"/>
                <path d="M11.2 37.4 C17.5 32.8 25.2 29 31.2 27.6"/>
                <path d="M52.8 37.4 C46.5 32.8 38.8 29 32.8 27.6"/>
            </g>
        </symbol>
    </svg>

    <header class="kepala-baris kepala-laut">
        <div class="kepala-halaman">
            <p class="kicker">Analisis DCPA dan TCPA, horizon {{ $utama }}</p>
            <h1>Risiko tabrakan kapal</h1>
            <p>
                DCPA adalah jarak terdekat dua kapal di masa depan. TCPA adalah waktu menuju jarak terdekat itu.
                Pasangan kapal disebut berisiko bila DCPA di bawah {{ $ambangTeks }}, sama dengan ambang di notebook.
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
            <span class="label-kecil">Metode prediksi</span>
            <div class="sakelar sakelar-kecil" role="group" aria-label="Pilih metode prediksi">
                @foreach ($metode as $m => $atur)
                    <button type="button" data-risiko-metode data-nilai="{{ $m }}" aria-pressed="{{ $m === $metodeAwal ? 'true' : 'false' }}">{{ $atur['nama'] }}</button>
                @endforeach
            </div>
        </div>
        <p class="kecil redup" aria-live="polite" id="risiko-keterangan">Semua visual di bawah mengikuti koridor dan metode terpilih.</p>
    </div>

    {{-- ================================================================ 1. ringkasan indikator --}}
    <section style="margin-top: 2.25rem" aria-labelledby="judul-indikator">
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
                            <p class="kpi-label">Pasangan kapal dinilai</p>
                            <p class="kpi-angka">{{ Angka::bulat($c['n_pasangan']) }}</p>
                            <p class="kpi-ket">{{ Angka::bulat($c['n_pasangan_mendekat'] ?? null) }} pasangan saling mendekat, radius {{ Angka::desimal(data_get($k, 'bersama.radius_km', 5), 0) }} km</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Pasangan berisiko</p>
                            <p class="kpi-angka">{{ Angka::bulat($berisiko) }}</p>
                            <p class="kpi-ket">DCPA asli di bawah {{ $ambangTeks }}, {{ Angka::bulat($c['risiko_TP'] ?? null) }} terdeteksi {{ $atur['nama'] }}</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Galat DCPA median</p>
                            <p class="kpi-angka">{{ Angka::desimal($c['galat_DCPA_median_m'] ?? null, 1) }}<small>m</small></p>
                            <p class="kpi-ket">rata-rata <span class="num">{{ Angka::desimal($c['galat_DCPA_mean_m'] ?? null, 1) }} m</span>, prediksi {{ $atur['nama'] }}</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Galat TCPA rata-rata</p>
                            <p class="kpi-angka">{{ Angka::desimal($c['galat_TCPA_mean_s_dalam_horizon'] ?? null, 0) }}<small>detik</small></p>
                            <p class="kpi-ket">pasangan dengan CPA di dalam horizon {{ $utama }}</p>
                        </div>
                    @else
                        <p class="redup">Hasil CPA lintasan uji bersama belum tersedia untuk koridor ini.</p>
                    @endif
                </div>
            @endforeach
        @endforeach
    </section>

    {{-- ================================================================ 2. adegan dua kapal dan informasi CPA --}}
    <section class="bento" style="margin-top: 2.25rem" aria-label="Skenario dua kapal">
        <div class="panel span-8">
            <div class="kepala-baris" style="margin-bottom: 0.85rem">
                <div>
                    <h3>Skenario dua kapal</h3>
                    <p class="kecil redup">Lintasan asli dan prediksi Kapal A dan Kapal B dari waktu acuan yang sama.</p>
                </div>
                <label class="pilih-skenario">
                    <span class="tersembunyi-visual">Pilih skenario</span>
                    <select id="risiko-skenario" aria-label="Pilih skenario pasangan kapal"></select>
                </label>
            </div>

            <div class="adegan-cpa">
                <svg id="adegan-cpa" viewBox="0 0 640 400" role="img" aria-label="Lintasan Kapal A dan Kapal B, titik CPA, dan posisi kapal pada waktu simulasi"></svg>
                <p class="adegan-cpa-kosong" id="adegan-cpa-kosong" hidden>Skenario pasangan kapal belum tersedia untuk koridor ini.</p>
            </div>

            <div class="legenda" style="margin-top: 0.85rem">
                <span class="kunci-kapal" style="--k: var(--kapal-a)"><svg viewBox="0 0 64 64" width="16" height="16" aria-hidden="true"><use href="#ikon-kapal"/></svg>Kapal A</span>
                <span class="kunci-kapal" style="--k: var(--kapal-b)"><svg viewBox="0 0 64 64" width="16" height="16" aria-hidden="true"><use href="#ikon-kapal"/></svg>Kapal B</span>
                <span class="kunci kunci-garis" style="--w: var(--tinta-redup)">Lintasan asli</span>
                <span class="kunci kunci-putus" style="--w: var(--tinta-redup)" id="legenda-prediksi">Prediksi MDS-DTW</span>
                <span class="kunci" style="--w: var(--cpa)">Titik CPA prediksi</span>
            </div>

            <div class="pemutar-cpa" role="group" aria-label="Kontrol simulasi pergerakan kapal">
                <button type="button" class="tombol tombol-ikon" id="risiko-putar" aria-label="Putar simulasi">
                    <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M4 2.5 L13 8 L4 13.5 Z" fill="currentColor"/></svg>
                </button>
                <label class="tersembunyi-visual" for="risiko-waktu">Waktu simulasi</label>
                <input type="range" id="risiko-waktu" min="0" max="600" step="5" value="0" aria-valuetext="0 detik">
                <output id="risiko-waktu-teks" for="risiko-waktu">0,0 menit</output>
            </div>
        </div>

        <div class="panel span-4">
            <h3>Informasi CPA</h3>
            <p id="risiko-kapal" class="kecil redup">Pilih skenario untuk melihat pasangan kapal.</p>
            <dl class="fakta" style="margin-top: 0.75rem">
                <dt>DCPA asli</dt><dd id="cpa-dcpa-asli">{{ Angka::KOSONG }}</dd>
                <dt id="cpa-dcpa-label">DCPA prediksi</dt><dd id="cpa-dcpa-pred">{{ Angka::KOSONG }}</dd>
                <dt>TCPA asli</dt><dd id="cpa-tcpa-asli">{{ Angka::KOSONG }}</dd>
                <dt id="cpa-tcpa-label">TCPA prediksi</dt><dd id="cpa-tcpa-pred">{{ Angka::KOSONG }}</dd>
                <dt>Galat DCPA dan TCPA</dt><dd id="cpa-galat">{{ Angka::KOSONG }}</dd>
                <dt>Jarak saat ini</dt><dd id="cpa-jarak-kini">{{ Angka::KOSONG }}</dd>
            </dl>
            <div class="status-risiko">
                <p class="label-kecil">Tingkat risiko</p>
                <p><span id="status-asli">{{ Angka::KOSONG }}</span> <span class="redup kecil">menurut lintasan asli</span></p>
                <p><span id="status-pred">{{ Angka::KOSONG }}</span> <span class="redup kecil" id="status-pred-ket">menurut prediksi</span></p>
            </div>
            <p class="panel-kaki">
                DCPA dan TCPA berasal dari fungsi cpa_lintasan() di notebook. Ambang risiko {{ $ambangTeks }}.
            </p>
        </div>

        <div class="panel span-12">
            <h3>Jarak antarkapal terhadap waktu</h3>
            <p>Jarak Kapal A dan Kapal B sepanjang horizon. Titik terendah tiap kurva adalah DCPA, posisinya pada sumbu waktu adalah TCPA.</p>
            <svg id="grafik-jarak" class="grafik-jarak" viewBox="0 0 960 260" role="img" aria-label="Jarak antarkapal menurut waktu untuk lintasan asli dan kedua prediksi"></svg>
            <div class="legenda" style="margin-top: 0.6rem">
                <span class="kunci kunci-garis" style="--w: var(--tinta)">Lintasan asli</span>
                <span class="kunci kunci-putus w-mds_dtw">Prediksi MDS-DTW</span>
                <span class="kunci kunci-titik w-fda_bfpca">Prediksi FDA-BFPCA</span>
                <span class="kunci kunci-putus" style="--w: var(--galat)">Ambang {{ $ambangTeks }}</span>
            </div>
        </div>
    </section>

    {{-- ================================================================ 3. klasifikasi tingkat risiko --}}
    <section class="bagian" aria-labelledby="judul-klasifikasi">
        <p class="kicker">Klasifikasi</p>
        <h2 id="judul-klasifikasi">Tingkat risiko dan ketepatan peringatan</h2>
        <p>
            Pasangan berisiko bila DCPA di bawah {{ $ambangTeks }}. Peringatan benar terjadi ketika lintasan asli dan prediksi sama-sama berisiko.
            Peringatan terlewat terjadi ketika hanya lintasan asli yang berisiko.
        </p>
        @foreach ($koridor as $kunci => $k)
            <div class="kisi kisi-2 rata-atas" data-risiko-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif>
                <div class="panel">
                    <h3>Matriks peringatan {{ $k['nama'] }}</h3>
                    <p>Lintasan uji bersama, {{ $utama }}, radius {{ Angka::desimal(data_get($k, 'bersama.radius_km', 5), 0) }} km.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat">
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
                    <p>Status risiko pasangan contoh menurut lintasan asli dan tiap prediksi.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat">
                            <thead><tr><th>Skenario</th><th class="angka">DCPA asli</th>@foreach ($metode as $m => $atur)<th class="angka">{{ $atur['nama'] }}</th>@endforeach</tr></thead>
                            <tbody>
                            @forelse (data_get($k, 'skenario.skenario', []) as $i => $s)
                                @php $status = fn ($v) => is_numeric($v) && $v < $ambang; @endphp
                                <tr>
                                    <th>{{ $i + 1 }}{{ $s['dari_notebook'] ? ', notebook' : '' }}</th>
                                    <td class="angka"><span class="{{ $status(data_get($s, 'cpa.asli.dcpa_m')) ? 'teks-risiko' : '' }}">{{ Angka::bulat(data_get($s, 'cpa.asli.dcpa_m')) }} m</span></td>
                                    @foreach ($metode as $m => $atur)
                                        <td class="angka"><span class="{{ $status(data_get($s, "cpa.{$m}.dcpa_m")) ? 'teks-risiko' : '' }}">{{ Angka::bulat(data_get($s, "cpa.{$m}.dcpa_m")) }} m</span></td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="{{ 2 + count($metode) }}" class="redup">Skenario belum tersedia.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki">
                        Angka berwarna merah menandai DCPA di bawah {{ $ambangTeks }} (berisiko). Skenario diambil dari semua waktu acuan,
                        sedangkan matriks peringatan memakai 500 waktu acuan acak. Karena itu skenario berisiko bisa muncul walau matriksnya nol.
                    </p>
                </div>
            </div>
        @endforeach
    </section>

    {{-- ================================================================ 4. perbandingan kedua pendekatan --}}
    <section class="bagian" aria-labelledby="judul-banding-cpa">
        <p class="kicker">Perbandingan</p>
        <h2 id="judul-banding-cpa">MDS-DTW dan FDA-BFPCA dalam kerangka IDCMSA-MSIFE</h2>
        <p>Kedua pendekatan dinilai pada lintasan uji dan waktu acuan yang sama. Angka tebal menandai hasil yang lebih baik.</p>
        @foreach ($koridor as $kunci => $k)
            <div class="kisi kisi-2 rata-atas" data-risiko-koridor-blok="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif>
                <div class="panel">
                    <h3>Lintasan uji bersama {{ $k['nama'] }}</h3>
                    <div class="gulir" style="margin-top: 0.75rem">
                        <table class="tabel tabel-rapat">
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
                    <p>Tiap pendekatan pada subset ujinya sendiri, radius {{ Angka::desimal(data_get($k, 'subset.mds_dtw.jarak_maks_km', 3), 0) }} km. Jumlah pasangannya berbeda, jadi angka ini bukan perbandingan setara.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat">
                            <thead><tr><th>Ukuran</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
                            <tbody>
                            @foreach (array_slice($barisBanding, 0, 4) as [$label, $kolom, $f])
                                <tr><th>{{ $label }}</th>@foreach ($metode as $m => $atur)<td class="angka">{{ $f(data_get($k, "subset.{$m}.{$kolom}")) }}</td>@endforeach</tr>
                            @endforeach
                            <tr><th>Peringatan benar / terlewat</th>@foreach ($metode as $m => $atur)<td class="angka">{{ Angka::bulat(data_get($k, "subset.{$m}.risiko_TP")) }} / {{ Angka::bulat(data_get($k, "subset.{$m}.risiko_FN")) }}</td>@endforeach</tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
        <p class="panel-kaki">Angka CPA disalin dari keluaran sel jalankan_cpa() di notebook. Skenario berasal dari siapkan_skenario_cpa() dan kandidat_skenario_cpa().</p>
    </section>
@endsection

@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/risiko.js')" defer></script>
@endpush
