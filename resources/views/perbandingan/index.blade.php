@extends('tata-letak.utama')

@section('judul', 'Perbandingan metode '.$koridor['nama'])

@php
    use App\Support\Angka;
    use App\Support\UjiStatistik;

    $kerangka = data_get($meta, 'kerangka', []);
    $tuning = $kerangka['horizon_tuning'] ?? '5 menit';
    $kunciMetode = array_keys($metode);
    $rentang = fn ($ci, $d = 4) => is_array($ci) && count($ci) === 2 ? Angka::desimal($ci[0], $d).' sampai '.Angka::desimal($ci[1], $d) : Angka::KOSONG;
    $e = fn (string $m, string $jalur) => data_get($embedding, "{$m}.{$jalur}");
    $barisEmbedding = [
        ['Cara meringkas lintasan', fn ($m) => $metode[$m]['uraian']],
        ['Waktu komputasi', fn ($m) => Angka::durasi($e($m, 'waktu_detik'))],
        ['Kelompok sebelum digabung', fn ($m) => Angka::bulat($e($m, 'awal.n_klaster'))],
        ['Batas anggota minimum', fn ($m) => Angka::bulat($e($m, 'min_anggota')).' lintasan'],
        ['Kelompok akhir', fn ($m) => Angka::bulat($e($m, 'n_klaster') ?? $e($m, 'akhir.n_klaster'))],
        ['Lintasan yang dipindahkan saat penggabungan', fn ($m) => Angka::persen($e($m, 'akhir.dipindah_persen'), 1)],
        ['Porsi kelompok terbesar', fn ($m) => Angka::persen($e($m, 'akhir.klaster_terbesar_persen'), 1)],
        ['Silhouette (makin tinggi makin baik)', fn ($m) => Angka::desimal($e($m, 'akhir.silhouette'), 3)],
        ['Davies-Bouldin (makin rendah makin baik)', fn ($m) => Angka::desimal($e($m, 'akhir.davies_bouldin'), 3)],
        ['Density-Based Clustering Validation (makin tinggi makin baik)', fn ($m) => Angka::desimal($e($m, 'akhir.DBCV'), 3)],
        ['Variansi dua komponen pertama', fn ($m) => Angka::persen($e($m, 'variansi_2_komponen'), 1)],
    ];
    $strataNama = ['semua' => 'Semua jendela', 'bergerak' => 'Kapal bergerak', 'diam' => 'Kapal diam'];
    $adaUji = collect($model)->contains(fn ($m) => collect(data_get($m, 'uji', []))->contains(fn ($u) => filled(data_get($u, 'metrik'))));
    $adaHaluan = collect($model)->contains(fn ($m) => filled(data_get($m, 'haluan')));
    $adaPasangan = data_get($pasangan, 'status', 'tersedia') === 'tersedia' && filled(data_get($pasangan, 'horizon'));
    $cpaBersama = data_get($pasangan, 'cpa_bersama');
    $namaKandidat = collect($model)->flatMap(fn ($m) => collect(data_get($m, 'kandidat', []))->pluck('nama'))->unique()->values();
    $stride = collect($model)->flatMap(fn ($m) => collect(data_get($m, 'stride', []))->pluck('langkah_jendela'))->unique()->sort()->values();
    $aktif = fn ($h) => $h === $utama ? 'aktif' : '';
    $sorot = fn ($h) => $h === $utama ? 'baris-sorot' : '';
    $namaMetode = fn ($m) => $metode[$m]['nama'] ?? $m;
    $aturDm = UjiStatistik::aturanDm($pasangan);
    $horizonDm = collect($horizon)->filter(fn ($h) => UjiStatistik::dm($pasangan, $h))->values();
    $daftarHorizon = collect($horizon)->map(fn ($h) => (int) $h)->join(', ', ', dan ').' menit';
    // nama kandidat di notebook ('asgd', 'adam + 6 layer') ditampilkan dengan nama optimizer lengkap
    $labelKandidat = function ($n) {
        $n = (string) $n;
        $opt = str_starts_with($n, 'asgd') ? 'Averaged Stochastic Gradient Descent' : (str_starts_with($n, 'adam') ? 'Adaptive Moment Estimation' : $n);

        return preg_match('/\+\s*(\d+)\s*layer/', $n, $c) ? $opt.', '.$c[1].' lapisan' : $opt;
    };
    $ADE = 'Average Displacement Error';
    $FDE = 'Final Displacement Error';
    $MDE = 'Maximum Displacement Error';
@endphp

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/perbandingan.css')">
@endpush

@section('isi')
    <header class="kepala-baris kepala-panel">
        <div class="kepala-halaman">
            <p class="kicker">Perbandingan metode, {{ $koridor['nama'] }}</p>
            <h1>Dua pendekatan peringkasan lintasan kapal</h1>
            <p>
                Pendekatan pertama adalah {{ $metode['mds_dtw']['nama'] }} ({{ $metode['mds_dtw']['singkatan'] }}).
                Pendekatan kedua adalah {{ $metode['fda_bfpca']['nama'] }} ({{ $metode['fda_bfpca']['singkatan'] }}).
                Setiap kelompok lintasan mendapat model prediksi sendiri untuk horizon {{ $daftarHorizon }}.
            </p>
        </div>
        <nav class="sakelar" aria-label="Pilih koridor">
            @foreach (config('msife.koridor') as $k => $atur)
                <a href="{{ route('perbandingan', $k) }}" aria-current="{{ $k === $kunci ? 'true' : 'false' }}">{{ $atur['nama'] }}</a>
            @endforeach
        </nav>
    </header>

    <nav class="isi-halaman" aria-label="Bagian halaman">
        <a href="#judul-skema">Metodologi</a>
        <a href="#judul-embedding">Pengelompokan</a>
        <a href="#judul-prediksi">Akurasi prediksi</a>
        <a href="#judul-uji">Data uji tiap pendekatan</a>
        <a href="#judul-pasangan">Evaluasi statistik</a>
        <a href="#judul-konfigurasi">Konfigurasi model</a>
        @if ($cpa || $cpaBersama) <a href="#judul-cpa">Closest Point of Approach</a> @endif
        <a href="#judul-interpretasi">Interpretasi</a>
    </nav>

    {{-- ================================================================ 1. metodologi --}}
    <section class="bagian" aria-labelledby="judul-skema">
        <p class="kicker">Metodologi</p>
        <h2 id="judul-skema">Deret waktu atau fungsi kontinu</h2>
        <p>
            Keduanya mengubah setiap lintasan menjadi satu titik dua dimensi. Titik itu lalu dikelompokkan dengan
            Improved Density Clustering with Mapping and Spatial Accessibility (IDCMSA). Perbedaannya ada pada cara mengukur kemiripan bentuk lintasan.
        </p>
        <div class="skema">
            <div class="skema-sisi" style="--w: var(--mds)">
                <h3><span class="kunci w-mds_dtw">{{ $metode['mds_dtw']['nama'] }}</span></h3>
                <svg viewBox="0 0 360 130" role="img" aria-label="Skema: dua lintasan disejajarkan dengan Dynamic Time Warping, matriks jarak, lalu Multidimensional Scaling dua dimensi">
                    <polyline points="10,40 50,30 90,42 130,28 170,36" fill="none" stroke="#1f6fc5" stroke-width="2.5"/>
                    <polyline points="10,90 40,80 80,95 120,78 170,88" fill="none" stroke="#0f2740" stroke-width="2.5"/>
                    @foreach ([[10, 40, 10, 90], [50, 30, 40, 80], [90, 42, 80, 95], [130, 28, 120, 78], [170, 36, 170, 88]] as [$x1, $y1, $x2, $y2])
                        <line x1="{{ $x1 }}" y1="{{ $y1 }}" x2="{{ $x2 }}" y2="{{ $y2 }}" stroke="#94a3b8" stroke-dasharray="3 3"/>
                    @endforeach
                    <text x="195" y="22" font-size="11" fill="#475569">matriks jarak n × n</text>
                    @for ($i = 0; $i < 5; $i++) @for ($j = 0; $j < 5; $j++)
                        <rect x="{{ 200 + $j * 14 }}" y="{{ 32 + $i * 14 }}" width="12" height="12" rx="2" fill="#1f6fc5" fill-opacity="{{ $i === $j ? 0.06 : round(0.15 + (($i * 7 + $j * 3) % 10) / 14, 2) }}"/>
                    @endfor @endfor
                    <path d="M284 66 H302 M296 60 L303 66 L296 72" fill="none" stroke="#94a3b8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    @foreach ([[318, 50], [330, 64], [342, 46], [325, 92], [345, 88]] as [$x, $y])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="4" fill="#1f6fc5"/>
                    @endforeach
                </svg>
                <ol>
                    <li>Lintasan diproyeksikan ke Universal Transverse Mercator, lalu tiap pasangan disejajarkan dengan Dynamic Time Warping.</li>
                    <li>Matriks jarak dari {{ Angka::bulat(data_get($embedding, 'mds_dtw.parameter.pasangan_dtw')) }} pasangan diringkas Multidimensional Scaling klasik ke dua dimensi.</li>
                    <li>Perhitungan Dynamic Time Warping memakan waktu {{ Angka::durasi(data_get($embedding, 'mds_dtw.waktu_detik')) }}. Biayanya tumbuh kuadratik terhadap jumlah lintasan.</li>
                </ol>
            </div>
            <div class="skema-sisi" style="--w: var(--fda)">
                <h3><span class="kunci w-fda_bfpca">{{ $metode['fda_bfpca']['nama'] }}</span></h3>
                <svg viewBox="0 0 360 130" role="img" aria-label="Skema: lintasan dimuluskan B-spline menjadi fungsi kontinu, komponen utama fungsional, lalu skor dua dimensi">
                    <path d="M10 80 C 50 20, 90 110, 130 50 S 170 60, 180 55" fill="none" stroke="#0f9b8e" stroke-width="2.5"/>
                    @foreach ([[10, 80], [38, 48], [64, 66], [96, 74], [130, 50], [160, 58], [180, 55]] as [$x, $y])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="3" fill="#fff" stroke="#0f9b8e" stroke-width="1.5"/>
                    @endforeach
                    <text x="195" y="22" font-size="11" fill="#475569">komponen utama fungsional</text>
                    <path d="M200 70 C 220 40, 240 40, 270 70" fill="none" stroke="#0f9b8e" stroke-width="2"/>
                    <path d="M200 90 C 225 105, 250 75, 270 92" fill="none" stroke="#0f9b8e" stroke-width="2" stroke-opacity="0.5"/>
                    <path d="M284 66 H302 M296 60 L303 66 L296 72" fill="none" stroke="#94a3b8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    @foreach ([[318, 52], [334, 60], [344, 44], [322, 90], [342, 96]] as [$x, $y])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="4" fill="#0f9b8e"/>
                    @endforeach
                </svg>
                <ol>
                    <li>Tiap lintasan dimuluskan dengan basis B-spline menjadi kurva kontinu x(t) dan y(t).</li>
                    <li>Bivariate Functional Principal Component Analysis meringkas kurva itu. Dua komponen pertama menjelaskan {{ Angka::persen(data_get($embedding, 'fda_bfpca.variansi_2_komponen'), 1) }} variansi.</li>
                    <li>Prosesnya memakan waktu {{ Angka::durasi(data_get($embedding, 'fda_bfpca.waktu_detik')) }}. Biayanya tumbuh linear terhadap jumlah lintasan.</li>
                </ol>
            </div>
        </div>
    </section>

    {{-- ================================================================ 2. hasil pengelompokan --}}
    <section class="bagian" aria-labelledby="judul-embedding">
        <p class="kicker">Hasil pengelompokan</p>
        <h2 id="judul-embedding">Kelompok lintasan dan waktu komputasi</h2>
        <p>
            Kedua pendekatan memetakan @angka(data_get($embedding, 'mds_dtw.n_lintasan') ?? data_get($embedding, 'fda_bfpca.n_lintasan')) lintasan
            {{ $koridor['nama'] }} ke ruang dua dimensi. Improved Density Clustering with Mapping and Spatial Accessibility lalu mengelompokkannya menurut kemiripan pola.
        </p>

        @if ($embedding)
            <div class="kisi kisi-2 rata-atas banding-metode">
                @foreach ($kunciMetode as $m)
                    <div class="panel" style="--w: var(--{{ $m === 'mds_dtw' ? 'mds' : 'fda' }})">
                        <h3><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></h3>
                        <dl class="statistik-eda">
                            <div><dt>kelompok lintasan akhir</dt><dd>{{ Angka::bulat($e($m, 'n_klaster') ?? $e($m, 'akhir.n_klaster')) }}</dd></div>
                            <div><dt>waktu komputasi</dt><dd>{{ Angka::durasi($e($m, 'waktu_detik')) }}</dd></div>
                            <div><dt>kelompok sebelum digabung</dt><dd>{{ Angka::bulat($e($m, 'awal.n_klaster')) }}</dd></div>
                            <div><dt>porsi kelompok terbesar</dt><dd>{{ Angka::persen($e($m, 'akhir.klaster_terbesar_persen'), 1) }}</dd></div>
                        </dl>
                    </div>
                @endforeach
            </div>

            <div class="panel" style="margin-top: 1.5rem">
                <div class="panel-kepala">
                    <div>
                        <h3>Rincian ukuran pengelompokan</h3>
                        <p>Kualitas pemisahan kelompok dan proses penggabungan kelompok kecil.</p>
                    </div>
                </div>
                <div class="gulir">
                    <table class="tabel tabel-lebar">
                        <thead>
                        <tr>
                            <th>Ukuran</th>
                            @foreach ($metode as $m => $atur)
                                <th><span class="kepala-metode w-{{ $m }}">{{ $atur['nama'] }}</span></th>
                            @endforeach
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($barisEmbedding as [$label, $nilai])
                            <tr>
                                <th>{{ $label }}</th>
                                @foreach ($kunciMetode as $m)
                                    <td>{{ $nilai($m) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="panel-kaki">
                    Improved Density Clustering with Mapping and Spatial Accessibility menghasilkan banyak kelompok kecil. Kelompok di bawah batas
                    anggota minimum digabungkan ke kelompok terdekat agar tiap model punya cukup data latih.
                    <x-info label="Tentang waktu komputasi">Waktu {{ $metode['mds_dtw']['nama'] }} hanya mencakup perhitungan Dynamic Time Warping, belum termasuk langkah Multidimensional Scaling.</x-info>
                </p>
            </div>

            <div class="bento" style="margin-top: 1.5rem">
                <div class="panel span-7">
                    <h3>Distribusi ukuran kelompok</h3>
                    <p>Porsi lintasan di tiap kelompok, diurutkan dari yang terbesar. Kelompok besar biasanya mewakili alur pelayaran utama.</p>
                    <div class="grafik"><canvas id="grafik-klaster" role="img" aria-label="Porsi lintasan per kelompok untuk kedua pendekatan"></canvas></div>
                    <div class="legenda legenda-grafik" data-legenda="grafik-klaster"></div>
                </div>
                <div class="panel span-5">
                    <h3>Pengaruh batas anggota minimum</h3>
                    <p>Jumlah kelompok akhir bila batasnya diubah. Titik besar menandai batas yang dipakai.</p>
                    <div class="grafik"><canvas id="grafik-min-anggota" role="img" aria-label="Jumlah kelompok akhir menurut batas anggota minimum"></canvas></div>
                    <div class="legenda legenda-grafik" data-legenda="grafik-min-anggota"></div>
                </div>
                <div class="panel span-6">
                    <h3>Silhouette menurut batas anggota minimum</h3>
                    <p>Kualitas pemisahan kelompok untuk tiap pilihan batas. Nilai mendekati 1 berarti kelompok terpisah jelas.</p>
                    <div class="grafik grafik-pendek"><canvas id="grafik-silhouette" role="img" aria-label="Silhouette menurut batas anggota minimum"></canvas></div>
                    <div class="legenda legenda-grafik" data-legenda="grafik-silhouette"></div>
                </div>
                <div class="panel span-6">
                    <h3>Variansi tiap komponen fungsional</h3>
                    <p>Khusus {{ $metode['fda_bfpca']['nama'] }}. Dua komponen pertama menjadi koordinat titik lintasan.</p>
                    <div class="grafik grafik-pendek"><canvas id="grafik-variansi" role="img" aria-label="Persentase variansi tiap komponen utama fungsional"></canvas></div>
                </div>
            </div>

            @if ($adaLintasanKlaster)
                <div class="panel" style="margin-top: 1.5rem">
                    <div class="panel-kepala">
                        <div>
                            <h3>Peta lintasan per kelompok</h3>
                            <p>Cuplikan lintasan tiap kelompok pada peta geografis, diwarnai menurut kelompoknya.</p>
                        </div>
                        <div class="sakelar sakelar-kecil sakelar-bungkus" role="group" aria-label="Pendekatan pengelompokan">
                            @foreach ($metode as $m => $atur)
                                <button type="button" data-klaster-metode="{{ $m }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $atur['nama'] }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="peta" id="peta-klaster" tabindex="0" role="application" aria-label="Peta lintasan per kelompok"></div>
                    <div class="legenda" id="legenda-klaster" style="margin-top: 1rem"></div>
                </div>
            @endif
        @else
            <div class="kosong"><h3>Data pengelompokan belum ada</h3><p>Impor hasil ekspor notebook di halaman Data notebook.</p></div>
        @endif
    </section>

    {{-- ================================================================ pemilih horizon global: menempel untuk semua bagian hasil prediksi --}}
    <div class="panggung-horizon panggung-hasil">
        <div class="panggung-pilih">
            <span class="label-kecil">Horizon prediksi</span>
            <div class="sakelar" role="group" aria-label="Horizon prediksi untuk semua grafik dan tabel prediksi">
                @foreach ($horizon as $h)
                    <button type="button" data-horizon data-nilai="{{ $h }}" aria-pressed="{{ $h === $utama ? 'true' : 'false' }}">{{ ucfirst($h) }}</button>
                @endforeach
            </div>
        </div>
        <p class="kecil" aria-live="polite" id="keterangan-horizon">Grafik dan tabel prediksi di bawah mengikuti horizon {{ $utama }}.</p>
    </div>

    {{-- ================================================================ 3. akurasi prediksi --}}
    <section class="bagian" aria-labelledby="judul-prediksi">
        <p class="kicker">Hasil prediksi</p>
        <h2 id="judul-prediksi">Akurasi pada lintasan uji bersama</h2>
        @if ($adaPasangan)
            @php $pu = data_get($pasangan, "horizon.{$utama}"); @endphp
            <p>
                Sebanyak @angka(data_get($pu, 'lintasan_bersama')) lintasan masuk subset uji kedua pendekatan sekaligus. Pada lintasan ini kedua model
                memprediksi dari titik awal yang sama{{ data_get($pu, 'titik_awal_identik') === false ? ', meski tidak semua titik awal identik' : '' }},
                sehingga selisih galatnya berasal dari pendekatan.
            </p>
        @endif

        @foreach ($horizon as $h)
            @php
                $b = data_get($pasangan, "horizon.{$h}.strata.bergerak");
                $fdaPersen = (float) data_get($b, 'fda_lebih_baik_persen', 0);
                $dm = UjiStatistik::dm($pasangan, $h);
                $unggulLintasan = $fdaPersen > 50 ? 'fda_bfpca' : 'mds_dtw';
            @endphp
            <div data-h-blok="{{ $h }}" class="{{ $aktif($h) }} panggung-kpi">
                @if ($b)
                    <div class="kpi-deret">
                        <div class="kpi">
                            <p class="kpi-label"><span class="kunci w-fda_bfpca">{{ $metode['fda_bfpca']['nama'] }}</span></p>
                            <p class="kpi-angka">{{ Angka::desimal($b['ADE_fda'], 3) }}<small>km</small></p>
                            <p class="kpi-ket">{{ $ADE }} kapal bergerak
                                <x-info label="Tentang Average Displacement Error">Rata-rata jarak antara posisi prediksi dan posisi sebenarnya sepanjang horizon. Makin kecil, makin akurat.</x-info></p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label"><span class="kunci w-mds_dtw">{{ $metode['mds_dtw']['nama'] }}</span></p>
                            <p class="kpi-angka">{{ Angka::desimal($b['ADE_mds'], 3) }}<small>km</small></p>
                            <p class="kpi-ket">{{ $ADE }} pada jendela dan titik awal yang sama</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Lintasan dengan galat lebih kecil</p>
                            <p class="kpi-angka">{{ Angka::persen($fdaPersen > 50 ? $fdaPersen : 100 - $fdaPersen, 1) }}</p>
                            <p class="kpi-ket">dimenangkan {{ $namaMetode($unggulLintasan) }}, dari {{ Angka::bulat($b['n_lintasan']) }} lintasan uji bersama</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Uji Diebold-Mariano
                                <x-info label="Tentang uji Diebold-Mariano">Menguji apakah selisih galat kedua pendekatan pada lintasan yang sama berbeda nyata. Nilai p di bawah 0,05 berarti berbeda nyata.</x-info></p>
                            @if ($dm)
                                <p class="kpi-angka"><small style="margin: 0 0.3rem 0 0">p</small>{{ Angka::nilaiP($dm['p']) }}</p>
                                <p class="kpi-ket">
                                    <span class="tanda {{ $dm['signifikan'] ? 'tanda-signifikan' : 'tanda-tidak' }}">{{ $dm['signifikan'] ? 'Signifikan.' : 'Tidak signifikan.' }}</span>
                                    Statistik <span class="num">{{ Angka::desimal($dm['statistik'], 4) }}</span>, galat {{ $namaMetode($dm['unggul']) }} lebih rendah.
                                </p>
                            @else
                                <p class="kpi-angka">{{ Angka::KOSONG }}</p>
                                <p class="kpi-ket">Horizon ini belum diuji.</p>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="kosong">
                        <h3>Uji berpasangan {{ $h }} belum tersedia</h3>
                        <p>Hasil tiap pendekatan untuk horizon ini tetap tersedia di bagian berikutnya.</p>
                    </div>
                @endif
            </div>
        @endforeach

        @if ($adaPasangan)
            <div class="bento" style="margin-top: 1.75rem">
                <div class="panel span-7">
                    <h3>Sebaran galat per lintasan</h3>
                    <p>Setiap titik adalah {{ $ADE }} satu lintasan uji bersama. Sebaran yang lebih rendah dan rapat berarti galat lebih kecil dan stabil.
                        <x-info label="Cara membaca grafik">Garis mendatar menunjukkan median. Garis putus menunjukkan acuan kecepatan tetap pada jendela uji tiap pendekatan.</x-info></p>
                    <div class="grafik grafik-tinggi"><canvas id="grafik-sebaran" role="img" aria-label="Sebaran Average Displacement Error per lintasan untuk kedua pendekatan pada horizon terpilih"></canvas></div>
                    <div class="legenda legenda-grafik" data-legenda="grafik-sebaran"></div>
                </div>
                <div class="span-5" style="min-width: 0">
                    @foreach ($horizon as $h)
                        @php
                            $b = data_get($pasangan, "horizon.{$h}.strata.bergerak");
                            $s = data_get($pasangan, "horizon.{$h}.strata.semua");
                            $fdaPersen = (float) data_get($b, 'fda_lebih_baik_persen', 0);
                            $cvFda = data_get($model, "fda_bfpca.uji.{$h}.metrik.bergerak.cv.ADE_km");
                            $cvMds = data_get($model, "mds_dtw.uji.{$h}.metrik.bergerak.cv.ADE_km");
                            $maks = $b ? max($b['ADE_fda'], $b['ADE_mds'], (float) $cvFda, (float) $cvMds, 0.0001) * 1.08 : 1;
                            $dm = UjiStatistik::dm($pasangan, $h);
                        @endphp
                        <div class="panel {{ $aktif($h) }}" data-h-blok="{{ $h }}">
                            <h3>Lintasan yang lebih akurat, {{ $h }}</h3>
                            @if ($b)
                                <p>Porsi lintasan tempat tiap pendekatan bergalat lebih kecil, dari {{ Angka::bulat($b['n_lintasan']) }} lintasan dan {{ Angka::bulat($b['n_jendela']) }} jendela bergerak.</p>
                                <div class="menang-kalah" role="img" aria-label="{{ $metode['fda_bfpca']['nama'] }} unggul pada {{ Angka::persen($fdaPersen, 1) }} lintasan, {{ $metode['mds_dtw']['nama'] }} pada {{ Angka::persen(100 - $fdaPersen, 1) }}">
                                    <span style="width: {{ round($fdaPersen, 2) }}%; background: var(--fda)"></span>
                                    <span style="width: {{ round(100 - $fdaPersen, 2) }}%; background: var(--mds)"></span>
                                </div>
                                <div class="menang-kalah-ket menang-kalah-tumpuk">
                                    <span class="kunci w-fda_bfpca"><span><strong class="num">{{ Angka::persen($fdaPersen, 1) }}</strong> {{ $metode['fda_bfpca']['nama'] }}</span></span>
                                    <span class="kunci w-mds_dtw"><span><strong class="num">{{ Angka::persen(100 - $fdaPersen, 1) }}</strong> {{ $metode['mds_dtw']['nama'] }}</span></span>
                                </div>
                                <h4 class="sub-judul">{{ $ADE }} (km)</h4>
                                <div class="bar-tumpuk">
                                    @foreach ([['fda', $metode['fda_bfpca']['nama'], $b['ADE_fda']], ['mds', $metode['mds_dtw']['nama'], $b['ADE_mds']], ['cv', 'Kecepatan tetap pada jendela uji '.$metode['fda_bfpca']['nama'], $cvFda], ['cv', 'Kecepatan tetap pada jendela uji '.$metode['mds_dtw']['nama'], $cvMds]] as [$w, $nama, $v])
                                        <div class="bar-tumpuk-baris">
                                            <span class="bar-tumpuk-label">{{ $nama }}</span>
                                            <span class="bar-jalur"><span class="bar-isi" style="--w: var(--{{ $w }}); width: {{ is_numeric($v) ? round($v / $maks * 100, 1) : 0 }}%"></span></span>
                                            <span class="angka">{{ Angka::desimal($v, 3) }}</span>
                                        </div>
                                    @endforeach
                                </div>
                                <details class="rincian" style="margin-top: 1.1rem">
                                    <summary>Rincian uji statistik</summary>
                                    <div class="rincian-isi">
                                        <dl class="fakta fakta-tumpuk">
                                            <dt>Median selisih {{ $ADE }}, pendekatan kedua dikurangi pendekatan pertama</dt><dd>{{ Angka::desimal($b['median_selisih_ADE'], 4) }} km</dd>
                                            <dt>Selang kepercayaan 95% selisih {{ $ADE }}</dt><dd>{{ $rentang($b['ci95_selisih_ADE_km'] ?? null) }} km</dd>
                                            @if ($dm)
                                                <dt>Statistik Diebold-Mariano</dt><dd>{{ Angka::desimal($dm['statistik'], 4) }}</dd>
                                                <dt>Nilai p Diebold-Mariano</dt><dd>{{ Angka::nilaiP($dm['p']) }}</dd>
                                            @endif
                                        </dl>
                                        <table class="tabel tabel-rapat tabel-lebar" style="margin-top: 0.75rem">
                                            <thead><tr><th>Galat (km)</th>@foreach ($kunciMetode as $m)<th class="angka"><span class="kepala-metode w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></th>@endforeach</tr></thead>
                                            <tbody>
                                            <tr><th>{{ $FDE }}</th><td class="angka">@desimal($b['FDE_mds'], 3)</td><td class="angka">@desimal($b['FDE_fda'], 3)</td></tr>
                                            <tr><th>{{ $MDE }}</th><td class="angka">@desimal($b['MDE_mds'], 3)</td><td class="angka">@desimal($b['MDE_fda'], 3)</td></tr>
                                            @if ($s)
                                                <tr><th>{{ $ADE }}, semua jendela</th><td class="angka">@desimal($s['ADE_mds'], 3)</td><td class="angka">@desimal($s['ADE_fda'], 3)</td></tr>
                                            @endif
                                            </tbody>
                                        </table>
                                        <p class="panel-kaki">Pendekatan pertama adalah {{ $metode['mds_dtw']['nama'] }}, pendekatan kedua {{ $metode['fda_bfpca']['nama'] }}. Acuan kecepatan tetap dihitung pada seluruh jendela uji tiap pendekatan.</p>
                                    </div>
                                </details>
                            @else
                                <p>Belum tersedia untuk horizon ini.</p>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="panel span-6">
                    <h3>{{ $ADE }} per lintasan, berpasangan</h3>
                    <p>Setiap titik adalah satu lintasan. Titik di bawah garis diagonal berarti {{ $metode['fda_bfpca']['nama'] }} lebih akurat pada lintasan itu.</p>
                    <div class="grafik grafik-tinggi"><canvas id="grafik-sebar" role="img" aria-label="Diagram sebar Average Displacement Error kedua pendekatan per lintasan pada horizon terpilih"></canvas></div>
                    <div class="legenda legenda-grafik" data-legenda="grafik-sebar"></div>
                </div>
                <div class="panel span-6">
                    <h3>Galat tiap menit</h3>
                    <p>Galat rata-rata kapal bergerak pada tiap menit ke depan. Kurva yang menanjak menunjukkan galat menumpuk makin jauh prediksi dibuat.
                        <x-info label="Tentang kurva">Kurva memakai model horizon terpilih dan data uji tiap pendekatan.</x-info></p>
                    <div class="grafik grafik-tinggi"><canvas id="grafik-kurva" role="img" aria-label="Galat rata-rata tiap menit untuk horizon terpilih"></canvas></div>
                    <div class="legenda legenda-grafik" data-legenda="grafik-kurva"></div>
                </div>
            </div>
        @else
            <div class="kosong" style="margin-top: 1.5rem">
                <h3>Uji berpasangan belum tersedia</h3>
                <p>
                    Hasil uji berpasangan untuk {{ $koridor['nama'] }} belum ada di data notebook. Jalankan sel ekspor
                    (<code>notebook/ekspor_dashboard.py</code>), lalu impor berkasnya di halaman Data notebook.
                </p>
            </div>
        @endif
    </section>

    {{-- ================================================================ 4. data uji tiap pendekatan --}}
    <section class="bagian" aria-labelledby="judul-uji">
        <p class="kicker">Hasil prediksi, mengikuti horizon terpilih</p>
        <h2 id="judul-uji">Hasil pada data uji tiap pendekatan</h2>
        <p>
            Tiap pendekatan diuji pada subset ujinya sendiri, yaitu 10% lintasan per kelompok. Jendela prediksi bergeser sejauh horizon
            sehingga tidak tumpang tindih. Kapal disebut bergerak bila berpindah minimal
            {{ Angka::bulat($kerangka['ambang_gerak_m_per_menit'] ?? 50) }} m per menit.
        </p>

        @if ($adaUji)
            <div class="bento">
                <div class="panel span-7">
                    <div class="panel-kepala">
                        <div>
                            <h3>Galat kapal bergerak menurut horizon
                                <x-info label="Tentang ketiga ukuran galat">Average Displacement Error adalah rata-rata galat sepanjang horizon. Final Displacement Error adalah galat pada menit terakhir. Maximum Displacement Error adalah galat terbesar dalam satu jendela.</x-info></h3>
                        </div>
                        <div class="sakelar sakelar-kecil sakelar-bungkus" role="group" aria-label="Ukuran galat">
                            <button type="button" data-horizon-metrik="ADE_km" aria-pressed="true">{{ $ADE }}</button>
                            <button type="button" data-horizon-metrik="FDE_km" aria-pressed="false">{{ $FDE }}</button>
                            <button type="button" data-horizon-metrik="MDE_km" aria-pressed="false">{{ $MDE }}</button>
                        </div>
                    </div>
                    <div class="grafik grafik-tinggi"><canvas id="grafik-horizon" role="img" aria-label="Galat kapal bergerak kedua pendekatan dan kecepatan tetap menurut horizon"></canvas></div>
                    <div class="legenda legenda-grafik" data-legenda="grafik-horizon"></div>
                </div>

                <div class="panel span-5">
                    <h3>Selang kepercayaan 95%, kapal bergerak
                        <x-info label="Tentang bootstrap">Selang dihitung dengan bootstrap, yaitu mengambil ulang lintasan secara acak sebanyak {{ Angka::bulat($kerangka['n_bootstrap'] ?? 2000) }} kali. Pengambilan per lintasan menjaga keterkaitan antarjendela dalam satu lintasan.</x-info></h3>
                    <p>Rentang tempat {{ $ADE }} sebenarnya kemungkinan besar berada, serta selisihnya terhadap acuan kecepatan tetap.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-lebar tabel-ringkas">
                            <thead>
                            <tr><th>Horizon</th><th class="angka">Galat (km)</th><th class="angka">Selang kepercayaan 95%</th><th class="angka">Selang selisih model dan kecepatan tetap</th></tr>
                            </thead>
                            @foreach ($kunciMetode as $m)
                                <tbody>
                                <tr><th colspan="4" scope="rowgroup"><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></th></tr>
                                @foreach ($horizon as $h)
                                    @php
                                        $u = data_get($model, "{$m}.uji.{$h}");
                                        $ciCv = data_get($u, 'ci95_selisih_model_cv');
                                    @endphp
                                    @continue(! $u)
                                    <tr class="{{ $sorot($h) }}" data-h-baris="{{ $h }}">
                                        <th>{{ $h }}</th>
                                        <td class="angka">@desimal(data_get($u, 'metrik.bergerak.model.ADE_km'), 4)</td>
                                        <td class="angka">{{ $rentang(data_get($u, 'ci95_ADE_bergerak')) }}</td>
                                        <td class="angka">{{ $rentang($ciCv) }}{{ is_array($ciCv) && $ciCv[0] < 0 && $ciCv[1] > 0 ? ' *' : '' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                    <p class="panel-kaki">Selisih positif berarti model lebih buruk daripada kecepatan tetap. Tanda * berarti selang memuat nol, jadi keduanya tidak berbeda nyata.</p>
                </div>

                @foreach ($horizon as $h)
                    <div class="panel span-12 {{ $aktif($h) }}" data-h-blok="{{ $h }}">
                        <div class="panel-kepala">
                            <div>
                                <h3>{{ $ADE }} model dan dua acuan, {{ $h }}
                                    <x-info label="Tentang acuan">Kecepatan tetap meneruskan kecepatan dan arah terakhir kapal. Posisi tetap menganggap kapal diam di posisi terakhir. Model yang baik harus lebih akurat daripada keduanya.</x-info></h3>
                                <p>Galat dalam km pada subset uji tiap pendekatan, dipilah menurut kondisi kapal.</p>
                            </div>
                        </div>
                        <div class="gulir">
                            <table class="tabel tabel-rapat tabel-lebar">
                                <thead><tr><th>Pendekatan</th><th class="angka">Model</th><th class="angka">Kecepatan tetap</th><th class="angka">Posisi tetap</th></tr></thead>
                                <tbody>
                                @foreach ($strataNama as $s => $nama)
                                    @continue(! collect($kunciMetode)->contains(fn ($m) => filled(data_get($model, "{$m}.uji.{$h}.metrik.{$s}"))))
                                    <tr><th colspan="4" scope="rowgroup">{{ $nama }}</th></tr>
                                    @foreach ($kunciMetode as $m)
                                        @php $mt = data_get($model, "{$m}.uji.{$h}.metrik.{$s}"); @endphp
                                        @continue(! $mt)
                                        <tr>
                                            <td><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></td>
                                            <td class="angka">@desimal(data_get($mt, 'model.ADE_km'), 4)</td>
                                            <td class="angka">@desimal(data_get($mt, 'cv.ADE_km'), 4)</td>
                                            <td class="angka">@desimal(data_get($mt, 'diam.ADE_km'), 4)</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="panel-kaki">
                            @foreach ($kunciMetode as $m)
                                @if ($u = data_get($model, "{$m}.uji.{$h}"))
                                    {{ $metode[$m]['nama'] }} memakai @angka($u['n_lintasan']) lintasan dan @angka($u['n_jendela']) jendela, @angka($u['n_bergerak']) di antaranya bergerak.
                                @endif
                            @endforeach
                        </p>
                    </div>
                @endforeach
            </div>
        @else
            <div class="kosong"><h3>Belum ada hasil uji</h3><p>Impor hasil ekspor notebook di halaman Data notebook.</p></div>
        @endif
    </section>

    {{-- ================================================================ 5. per kelompok dan kondisi haluan --}}
    @if ($adaUji)
        <section class="bagian" aria-labelledby="judul-klaster-uji">
            <p class="kicker">Rincian galat, mengikuti horizon terpilih</p>
            <h2 id="judul-klaster-uji">Per kelompok lintasan dan kondisi haluan</h2>
            <p>Setiap kelompok punya model Multi-Source Information Fusion Enhanced Network (MSIFE) sendiri, sehingga akurasinya bisa berbeda menurut pola alur pelayarannya.</p>
            @foreach ($horizon as $h)
                <div class="kisi kisi-2 rata-atas {{ $aktif($h) }}" data-h-blok="{{ $h }}">
                    @foreach ($kunciMetode as $m)
                        @php
                            $pk = collect(data_get($model, "{$m}.per_klaster.{$h}", []));
                            $maks = max($pk->max('ADE_km_bergerak') ?? 0, 0.0001);
                        @endphp
                        <div class="panel">
                            <h3><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></h3>
                            <p>Per kelompok lintasan, horizon {{ $h }}.</p>
                            @if ($pk->isEmpty())
                                <p>Belum ada data.</p>
                            @else
                                <div class="gulir">
                                    <table class="tabel tabel-rapat tabel-lebar">
                                        <thead>
                                        <tr><th class="angka">Kelompok</th><th class="angka">Lintasan uji</th><th class="angka">Jendela bergerak</th><th class="angka">Epoch</th><th>{{ $ADE }} kapal bergerak (km)</th></tr>
                                        </thead>
                                        <tbody>
                                        @foreach ($pk as $r)
                                            <tr>
                                                <th class="angka">{{ $r['cluster'] }}</th>
                                                <td class="angka">@angka($r['n_lintasan'])</td>
                                                <td class="angka">@angka($r['n_bergerak'])</td>
                                                <td class="angka">{{ $r['epoch'] ?? Angka::KOSONG }}</td>
                                                <td>
                                                    <div class="batang-sel">
                                                        <div><div class="batang batang-{{ $m === 'mds_dtw' ? 'mds' : 'fda' }}" style="width: {{ round(($r['ADE_km_bergerak'] ?? 0) / $maks * 100, 1) }}%"></div></div>
                                                        <span class="angka">@desimal($r['ADE_km_bergerak'] ?? null, 3)</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach

            @if ($adaHaluan)
                <div class="panel" style="margin-top: 1.5rem">
                    <div class="panel-kepala">
                        <div>
                            <h3>Lurus dan manuver</h3>
                            <p>
                                Jendela disebut lurus bila total perubahan haluan sepanjang horizon di bawah
                                {{ Angka::bulat(data_get($kerangka, 'haluan_deg.lurus', 5)) }}°, dan manuver bila perubahannya minimal
                                {{ Angka::bulat(data_get($kerangka, 'haluan_deg.manuver', 30)) }}°. {{ $ADE }} dalam km, baris horizon terpilih disorot.
                            </p>
                        </div>
                    </div>
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-lebar">
                            <thead>
                            <tr>
                                <th rowspan="2">Horizon</th><th rowspan="2">Kondisi</th>
                                @foreach ($metode as $m => $atur) <th colspan="4" class="angka kepala-grup"><span class="kepala-metode w-{{ $m }}">{{ $atur['nama'] }}</span></th> @endforeach
                            </tr>
                            <tr>
                                @foreach ($metode as $m => $atur)
                                    <th class="angka">Jendela</th><th class="angka">Model</th><th class="angka">Kecepatan tetap</th><th class="angka">Model unggul</th>
                                @endforeach
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($horizon as $h)
                                @continue(! collect($kunciMetode)->contains(fn ($m) => filled(data_get($model, "{$m}.haluan.{$h}"))))
                                @foreach (['lurus' => 'Lurus', 'manuver' => 'Manuver'] as $k => $label)
                                    <tr class="{{ $sorot($h) }}" data-h-baris="{{ $h }}">
                                        @if ($loop->first) <th rowspan="2">{{ $h }}</th> @endif
                                        <td>{{ $label }}</td>
                                        @foreach ($kunciMetode as $m)
                                            @php $hl = data_get($model, "{$m}.haluan.{$h}"); @endphp
                                            <td class="angka">@angka(data_get($hl, "jumlah.{$k}"))</td>
                                            <td class="angka">@desimal(data_get($hl, "metrik.{$k}.model.ADE_km"), 3)</td>
                                            <td class="angka">@desimal(data_get($hl, "metrik.{$k}.cv.ADE_km"), 3)</td>
                                            <td class="angka">@persen(data_get($hl, "unggul_dari_cv_persen.{$k}"), 1)</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki">
                        Kolom model unggul berisi persentase jendela dengan galat model lebih kecil daripada kecepatan tetap. Saat kapal lurus,
                        kecepatan tetap hampir selalu lebih baik. Keunggulan model baru terlihat pada manuver.
                    </p>
                </div>
            @endif
        </section>
    @endif

    {{-- ================================================================ 6. evaluasi statistik --}}
    <section class="bagian" aria-labelledby="judul-pasangan">
        <p class="kicker">Evaluasi statistik</p>
        <h2 id="judul-pasangan">Uji berpasangan pada lintasan yang sama</h2>
        @if ($adaPasangan)
            <p>
                Selisih galat kedua pendekatan diuji pada lintasan uji bersama. Kesetaraan kedua subset uji diperiksa lebih dulu dengan
                Permutational Multivariate Analysis of Variance dan Permutational Multivariate Analysis of Dispersion di
                <a href="{{ route('koridor') }}#judul-uji-sebaran">halaman Koridor</a>.
            </p>

            <div class="panel">
                <div class="panel-kepala">
                    <div>
                        <h3>Ringkasan per horizon</h3>
                        <p>{{ $ADE }} kapal bergerak dan semua jendela dalam km. Baris horizon terpilih disorot.</p>
                    </div>
                </div>
                <div class="gulir">
                    <table class="tabel tabel-rapat tabel-lebar">
                        <thead>
                        <tr>
                            <th rowspan="2">Horizon</th><th class="angka" rowspan="2">Lintasan</th><th class="angka" rowspan="2">Jendela</th>
                            <th class="angka kepala-grup" colspan="2">{{ $ADE }}</th>
                            <th class="angka" rowspan="2">Lintasan dengan galat pendekatan kedua lebih kecil</th>
                            <th class="angka" rowspan="2">Median selisih</th>
                            <th class="angka" rowspan="2">Selang kepercayaan 95% selisih</th>
                        </tr>
                        <tr>
                            <th class="angka"><span class="kepala-metode w-mds_dtw">{{ $metode['mds_dtw']['nama'] }}</span></th>
                            <th class="angka"><span class="kepala-metode w-fda_bfpca">{{ $metode['fda_bfpca']['nama'] }}</span></th>
                        </tr>
                        </thead>
                        @foreach (['bergerak' => 'Kapal bergerak', 'semua' => 'Semua jendela'] as $s => $namaStrata)
                            <tbody>
                            <tr><th colspan="8" scope="rowgroup">{{ $namaStrata }}</th></tr>
                            @foreach ($horizon as $h)
                                @php $b = data_get($pasangan, "horizon.{$h}.strata.{$s}"); @endphp
                                @continue(! $b)
                                <tr class="{{ $sorot($h) }}" data-h-baris="{{ $h }}">
                                    <th>{{ $h }}</th>
                                    <td class="angka">@angka($b['n_lintasan'])</td>
                                    <td class="angka">@angka($b['n_jendela'])</td>
                                    <td class="angka {{ $b['ADE_mds'] < $b['ADE_fda'] ? 'unggul' : '' }}">@desimal($b['ADE_mds'], 4)</td>
                                    <td class="angka {{ $b['ADE_fda'] < $b['ADE_mds'] ? 'unggul' : '' }}">@desimal($b['ADE_fda'], 4)</td>
                                    <td class="angka">@persen($b['fda_lebih_baik_persen'], 1)</td>
                                    <td class="angka">@desimal($b['median_selisih_ADE'], 4)</td>
                                    <td class="angka">{{ $rentang($b['ci95_selisih_ADE_km'] ?? null) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
                <p class="panel-kaki">
                    Angka tebal menandai rata-rata galat yang lebih kecil. Selisih dihitung sebagai pendekatan kedua dikurangi pendekatan pertama.
                    Nilai negatif berarti pendekatan kedua lebih akurat.
                    <x-info label="Cara membaca tabel">Pendekatan pertama adalah {{ $metode['mds_dtw']['nama'] }}. Pendekatan kedua adalah {{ $metode['fda_bfpca']['nama'] }}. Selang kepercayaan selisih berasal dari bootstrap per lintasan. Rata-rata dan mayoritas lintasan bisa menunjuk arah berbeda bila segelintir lintasan bergalat besar mendominasi rata-rata.</x-info>
                </p>
            </div>

            <div class="panel" style="margin-top: 1.5rem" aria-labelledby="judul-dm">
                <div class="panel-kepala">
                    <div>
                        <h3 id="judul-dm">Uji Diebold-Mariano</h3>
                        <p>
                            Menguji secara formal apakah galat prediksi kedua pendekatan berbeda nyata, pada {{ $ADE }} per lintasan kapal bergerak.
                            Statistik positif berarti galat {{ $metode['mds_dtw']['nama'] }} lebih besar.
                        </p>
                    </div>
                </div>
                <p class="dm-atur">
                    Pengaturan uji memakai h = {{ $aturDm['h'] }}{{ $aturDm['hln'] ? ' dengan koreksi Harvey-Leybourne-Newbold untuk sampel kecil' : '' }}.
                    <x-info label="Tentang variansi uji">Variansi uji dihitung dari autokovarians selisih galat sampai lag h dikurangi satu.</x-info>
                </p>
                <div class="gulir" style="margin-top: 0.75rem">
                    <table class="tabel tabel-rapat tabel-lebar">
                        <thead>
                        <tr>
                            <th>Horizon</th><th class="angka">Lintasan</th><th class="angka">Jendela bergerak</th>
                            <th class="angka">Statistik Diebold-Mariano</th><th class="angka">Nilai p</th><th>Status pada α 0,05</th><th>Galat lebih rendah</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($horizon as $h)
                            @php
                                $dm = UjiStatistik::dm($pasangan, $h);
                                $b = data_get($pasangan, "horizon.{$h}.strata.bergerak");
                            @endphp
                            <tr class="{{ $sorot($h) }}" data-h-baris="{{ $h }}">
                                <th>{{ $h }}</th>
                                <td class="angka">{{ Angka::bulat($dm['n_lintasan'] ?? data_get($b, 'n_lintasan')) }}</td>
                                <td class="angka">{{ Angka::bulat($dm['n_jendela'] ?? data_get($b, 'n_jendela')) }}</td>
                                @if ($dm)
                                    <td class="angka">{{ Angka::desimal($dm['statistik'], 4) }}</td>
                                    <td class="angka">{{ Angka::nilaiP($dm['p']) }}</td>
                                    <td><span class="tanda {{ $dm['signifikan'] ? 'tanda-signifikan' : 'tanda-tidak' }}">{{ $dm['signifikan'] ? 'Signifikan' : 'Tidak signifikan' }}</span></td>
                                    <td><span class="kunci w-{{ $dm['unggul'] }}">{{ $namaMetode($dm['unggul']) }}</span></td>
                                @else
                                    <td class="angka">{{ Angka::KOSONG }}</td>
                                    <td class="angka">{{ Angka::KOSONG }}</td>
                                    <td><span class="tanda tanda-tidak">Belum diuji</span></td>
                                    <td>{{ Angka::KOSONG }}</td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="panel-kaki">
                    Uji dua sisi pada taraf α 0,05. Signifikan berarti galat kedua pendekatan berbeda nyata.
                    @if ($horizonDm->count() < count($horizon))
                        Notebook baru menjalankan uji Diebold-Mariano untuk horizon {{ $horizonDm->isEmpty() ? 'mana pun' : $horizonDm->implode(', ') }}.
                        Horizon lain terisi setelah sel ekspor dijalankan ulang.
                    @endif
                </p>
            </div>
            <div style="margin-top: 1.5rem">
                @include('perbandingan.uji-ks', ['ks' => data_get($pasangan, 'uji_ks'), 'metode' => $metode])
            </div>
        @else
            <div class="kosong">
                <h3>Uji berpasangan belum tersedia</h3>
                <p>
                    Hasil uji berpasangan untuk {{ $koridor['nama'] }} belum ada di data notebook. Jalankan sel ekspor
                    (<code>notebook/ekspor_dashboard.py</code>), yang menghitung ulang uji berpasangan semua horizon, lalu impor
                    berkasnya di halaman Data notebook.
                </p>
            </div>
            @if (data_get($pasangan, 'uji_ks'))
                <div style="margin-top: 1.5rem">@include('perbandingan.uji-ks', ['ks' => data_get($pasangan, 'uji_ks'), 'metode' => $metode])</div>
            @endif
        @endif
    </section>

    {{-- ================================================================ 7. pemilihan konfigurasi --}}
    <section class="bagian" aria-labelledby="judul-konfigurasi">
        <p class="kicker">Pelatihan</p>
        <h2 id="judul-konfigurasi">Pemilihan konfigurasi model</h2>
        <p>
            Pemilihan berlangsung dalam tiga langkah. Empat konfigurasi dilatih untuk horizon {{ $tuning }} dan yang galat validasinya
            terkecil dipilih. Berikutnya stride jendela latih ditentukan, lalu konfigurasi terpilih dilatih ulang untuk tiap horizon.
        </p>

        @if ($namaKandidat->isNotEmpty())
            <div class="bento">
                <div class="panel span-7">
                    <h3>Galat validasi tiap konfigurasi</h3>
                    <p>{{ $ADE }} validasi kapal bergerak pada horizon {{ $tuning }}. Sumbu memakai skala logaritmik karena galat Averaged Stochastic Gradient Descent jauh lebih besar.</p>
                    <div class="grafik"><canvas id="grafik-kandidat" role="img" aria-label="Average Displacement Error validasi kapal bergerak tiap konfigurasi model untuk kedua pendekatan, skala logaritmik"></canvas></div>
                    <div class="legenda legenda-grafik" data-legenda="grafik-kandidat"></div>
                </div>
                <div class="panel span-5">
                    <h3>Kandidat konfigurasi</h3>
                    <p>{{ $ADE }} validasi dalam km. Angka tebal bertanda centang menandai konfigurasi yang dipilih.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-lebar tabel-ringkas">
                            <thead><tr><th>Optimizer</th><th class="angka">Semua jendela</th><th class="angka">Kapal bergerak</th></tr></thead>
                            @foreach ($kunciMetode as $m)
                                <tbody>
                                <tr><th colspan="3" scope="rowgroup"><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></th></tr>
                                @foreach ($namaKandidat as $nama)
                                    @php
                                        $p = collect(data_get($model, "{$m}.kandidat", []))->firstWhere('nama', $nama);
                                        $dipilih = $p && data_get($model, "{$m}.terpilih") === $nama;
                                    @endphp
                                    @continue(! $p)
                                    <tr>
                                        <th>{{ $labelKandidat($nama) }}</th>
                                        <td class="angka">@desimal($p['ADE_val'] ?? null, 4)</td>
                                        <td class="angka {{ $dipilih ? 'unggul' : '' }}">@desimal($p['ADE_val_bergerak'] ?? null, 4){{ $dipilih ? ' ✓' : '' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                    <p class="panel-kaki">
                        Semua konfigurasi memakai hidden size {{ data_get($model, 'mds_dtw.kandidat.0.hidden_size', 8) }},
                        laju belajar {{ Angka::desimal(data_get($model, 'mds_dtw.kandidat.0.lr', 0.001), 3) }}, dan konteks {{ $kerangka['panjang_sekuens'] ?? 6 }} titik
                        atau {{ Angka::bulat(($kerangka['panjang_sekuens'] ?? 6) * ($kerangka['interval_s'] ?? 60) / 60) }} menit.
                    </p>
                </div>

                <div class="panel span-6">
                    <h3>Stride jendela latih
                        <x-info label="Tentang stride">Stride adalah jarak geser antarjendela latih. Stride besar mengurangi jumlah sekuens dan mempercepat pelatihan.</x-info></h3>
                    <p>Dipilih stride terbesar yang galat validasinya masih dalam 2% dari yang terbaik.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-lebar tabel-ringkas">
                            <thead><tr><th class="angka">Stride</th><th class="angka">Sekuens latih</th><th class="angka">Galat validasi kapal bergerak (km)</th></tr></thead>
                            @foreach ($kunciMetode as $m)
                                <tbody>
                                <tr><th colspan="3" scope="rowgroup"><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></th></tr>
                                @foreach ($stride as $s)
                                    @php
                                        $r = collect(data_get($model, "{$m}.stride", []))->firstWhere('langkah_jendela', $s);
                                        $dipilih = (int) data_get($model, "{$m}.stride_terpilih") === $s;
                                    @endphp
                                    @continue(! $r)
                                    <tr>
                                        <th class="angka">{{ $s }}</th>
                                        <td class="angka">@angka($r['n_sekuens_latih'] ?? null)</td>
                                        <td class="angka {{ $dipilih ? 'unggul' : '' }}">@desimal($r['ADE_val_bergerak'] ?? null, 4){{ $dipilih ? ' ✓' : '' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                    <p class="panel-kaki">
                        @foreach ($kunciMetode as $m)
                            Stride terpilih untuk {{ $metode[$m]['nama'] }} adalah {{ data_get($model, "{$m}.stride_terpilih") ?? Angka::KOSONG }}.
                        @endforeach
                        Epoch kandidat dikalikan stride agar jumlah langkah optimasinya setara.
                    </p>
                </div>
                <div class="panel span-6">
                    <h3>Validasi tiap horizon</h3>
                    <p>Konfigurasi dan stride terpilih dilatih terpisah untuk tiap horizon. Galat validasi kapal bergerak dalam km.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat tabel-lebar tabel-ringkas">
                            <thead><tr><th>Horizon</th><th class="angka">{{ $ADE }}</th><th class="angka">{{ $FDE }}</th></tr></thead>
                            @foreach ($kunciMetode as $m)
                                <tbody>
                                <tr><th colspan="3" scope="rowgroup"><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></th></tr>
                                @foreach ($horizon as $h)
                                    @php $r = collect(data_get($model, "{$m}.horizon", []))->firstWhere('nama', "msife {$h}"); @endphp
                                    <tr class="{{ $sorot($h) }}" data-h-baris="{{ $h }}">
                                        <th>{{ $h }}</th>
                                        <td class="angka">@desimal($r['ADE_val_bergerak'] ?? null, 4)</td>
                                        <td class="angka">@desimal($r['FDE_val_bergerak'] ?? null, 4)</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                </div>
            </div>
        @else
            <div class="kosong"><h3>Belum ada data pemilihan konfigurasi</h3><p>Impor hasil ekspor notebook di halaman Data notebook.</p></div>
        @endif
    </section>

    {{-- ================================================================ 8. Closest Point of Approach --}}
    @if ($cpa || $cpaBersama)
        <section class="bagian" aria-labelledby="judul-cpa">
            <p class="kicker">Penerapan horizon {{ $utama }}</p>
            <h2 id="judul-cpa">Peringatan jarak terdekat antarkapal</h2>
            <p>
                Prediksi posisi {{ $utama }} dipakai untuk menghitung Distance to Closest Point of Approach (DCPA) dan
                Time to Closest Point of Approach (TCPA). Pasangan disebut berisiko bila jarak terdekatnya di bawah
                {{ Angka::bulat(data_get($cpaBersama, 'ambang_dcpa_m') ?? data_get($cpa, 'mds_dtw.ambang_dcpa_m', 500)) }} m.
                Hasilnya dibandingkan dengan perhitungan dari posisi sebenarnya.
                <x-info label="Tentang pasangan mendekat">Pasangan mendekat adalah pasangan yang Time to Closest Point of Approach sebenarnya bernilai positif, artinya titik terdekat masih akan terjadi.</x-info>
            </p>

            @php
                $barisCpa = [
                    ['Pasangan kapal', 'n_pasangan', fn ($v) => Angka::bulat($v)],
                    ['Galat Distance to Closest Point of Approach rata-rata (m)', 'galat_DCPA_mean_m', fn ($v) => Angka::desimal($v, 1)],
                    ['Galat Distance to Closest Point of Approach median (m)', 'galat_DCPA_median_m', fn ($v) => Angka::desimal($v, 1)],
                    ['Korelasi Distance to Closest Point of Approach prediksi dan sebenarnya', 'korelasi_DCPA', fn ($v) => Angka::desimal($v, 3)],
                    ['Pasangan mendekat', 'n_pasangan_mendekat', fn ($v) => Angka::bulat($v)],
                    ['Galat Distance to Closest Point of Approach rata-rata, mendekat (m)', 'galat_DCPA_mean_m_mendekat', fn ($v) => Angka::desimal($v, 1)],
                    ['Galat Distance to Closest Point of Approach median, mendekat (m)', 'galat_DCPA_median_m_mendekat', fn ($v) => Angka::desimal($v, 1)],
                    ['Galat Time to Closest Point of Approach rata-rata, titik terdekat di dalam horizon (detik)', 'galat_TCPA_mean_s_dalam_horizon', fn ($v) => Angka::desimal($v, 1)],
                    ['Peringatan benar, palsu, dan terlewat', null, fn ($c) => Angka::bulat(data_get($c, 'risiko_TP')).', '.Angka::bulat(data_get($c, 'risiko_FP')).', dan '.Angka::bulat(data_get($c, 'risiko_FN'))],
                    ['Presisi peringatan', 'presisi_risiko', fn ($v) => Angka::persen(is_numeric($v) ? $v * 100 : null, 1)],
                    ['Recall peringatan', 'recall_risiko', fn ($v) => Angka::persen(is_numeric($v) ? $v * 100 : null, 1)],
                ];
                $nilaiCpa = fn ($c, $kunciCpa, $f) => $c ? ($kunciCpa === null ? $f($c) : $f(data_get($c, $kunciCpa))) : Angka::KOSONG;
            @endphp

            <div class="kisi kisi-2 rata-atas">
                @if ($cpaBersama)
                    <div class="panel">
                        <h3>Lintasan uji bersama</h3>
                        <p>
                            Kedua pendekatan dinilai pada @angka(data_get($cpaBersama, 'n_lintasan')) lintasan uji yang sama dengan pasangan kapal
                            berjarak sampai {{ Angka::desimal(data_get($cpaBersama, 'radius_km', 5), 0) }} km, sehingga hasilnya dapat dibandingkan langsung.
                        </p>
                        <div class="gulir">
                            <table class="tabel tabel-rapat tabel-lebar">
                                <thead><tr><th>Ukuran</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kepala-metode w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
                                <tbody>
                                @foreach ($barisCpa as [$label, $kunciCpa, $f])
                                    <tr>
                                        <th>{{ $label }}</th>
                                        @foreach ($kunciMetode as $m)
                                            <td class="angka">{{ $nilaiCpa(data_get($cpaBersama, $m), $kunciCpa, $f) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if ($cpa)
                    <div class="panel">
                        <h3>Seluruh subset uji tiap pendekatan</h3>
                        <p>
                            Tiap pendekatan dinilai pada subset ujinya sendiri dengan pasangan kapal berjarak sampai
                            {{ Angka::desimal(data_get($cpa, 'mds_dtw.jarak_maks_km', 3), 0) }} km. Jumlah pasangannya berbeda, jadi angka
                            di tabel ini bukan untuk dibandingkan langsung.
                        </p>
                        <div class="gulir">
                            <table class="tabel tabel-rapat tabel-lebar">
                                <thead><tr><th>Ukuran</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kepala-metode w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
                                <tbody>
                                <tr>
                                    <th>Waktu acuan dan jendela kapal</th>
                                    @foreach ($kunciMetode as $m)
                                        <td class="angka">@angka(data_get($cpa, "{$m}.n_waktu_acuan")) dan @angka(data_get($cpa, "{$m}.n_jendela_kapal"))</td>
                                    @endforeach
                                </tr>
                                @foreach ($barisCpa as [$label, $kunciCpa, $f])
                                    <tr>
                                        <th>{{ $label }}</th>
                                        @foreach ($kunciMetode as $m)
                                            <td class="angka">{{ $nilaiCpa($cpa[$m] ?? null, $kunciCpa, $f) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>
            <p class="panel-kaki">Simulasi pasangan kapal dan klasifikasi risiko lengkap tersedia di <a href="{{ route('risiko') }}">panel Risiko Tabrakan</a>.</p>
        </section>
    @endif

    {{-- ================================================================ 9. interpretasi (hanya merangkum angka di atas) --}}
    @php
        $bu = data_get($pasangan, "horizon.{$utama}.strata.bergerak");
        $dmUtama = UjiStatistik::dm($pasangan, $utama);
        $hAwal = $horizon[0] ?? null;
        $hAkhir = end($horizon) ?: null;
        $adeUji = fn ($m, $h) => data_get($model, "{$m}.uji.{$h}.metrik.bergerak.model.ADE_km");
        $nK = fn ($m) => $e($m, 'n_klaster') ?? $e($m, 'akhir.n_klaster');
    @endphp
    <section class="bagian" aria-labelledby="judul-interpretasi">
        <p class="kicker">Interpretasi</p>
        <h2 id="judul-interpretasi">Ringkasan temuan {{ $koridor['nama'] }}</h2>
        <p>Rangkuman ini hanya membaca ulang angka yang sudah ditampilkan pada bagian-bagian di atas.</p>
        <div class="pernyataan interpretasi">
            @if ($embedding)
                <div class="pernyataan-baris">
                    <h3>Pengelompokan</h3>
                    <p>
                        {{ $metode['mds_dtw']['nama'] }} membentuk {{ Angka::bulat($nK('mds_dtw')) }} kelompok dalam {{ Angka::durasi($e('mds_dtw', 'waktu_detik')) }}.
                        {{ $metode['fda_bfpca']['nama'] }} membentuk {{ Angka::bulat($nK('fda_bfpca')) }} kelompok dalam {{ Angka::durasi($e('fda_bfpca', 'waktu_detik')) }}.
                    </p>
                </div>
            @endif
            @if ($bu)
                @php $fdaLebihKecil = $bu['ADE_fda'] < $bu['ADE_mds']; $pu2 = (float) data_get($bu, 'fda_lebih_baik_persen', 0); @endphp
                <div class="pernyataan-baris">
                    <h3>Akurasi {{ $utama }}</h3>
                    <p>
                        Pada lintasan uji bersama, rata-rata galat {{ $metode[$fdaLebihKecil ? 'fda_bfpca' : 'mds_dtw']['nama'] }} lebih kecil.
                        Nilainya {{ Angka::desimal($fdaLebihKecil ? $bu['ADE_fda'] : $bu['ADE_mds'], 3) }} km dibanding {{ Angka::desimal($fdaLebihKecil ? $bu['ADE_mds'] : $bu['ADE_fda'], 3) }} km.
                        Dilihat per lintasan, {{ $metode[$pu2 > 50 ? 'fda_bfpca' : 'mds_dtw']['nama'] }} lebih akurat pada {{ Angka::persen($pu2 > 50 ? $pu2 : 100 - $pu2, 1) }} lintasan.
                    </p>
                </div>
            @endif
            @if ($dmUtama)
                <div class="pernyataan-baris">
                    <h3>Signifikansi</h3>
                    <p>
                        Uji Diebold-Mariano horizon {{ $utama }} menghasilkan nilai p {{ Angka::nilaiP($dmUtama['p']) }}.
                        {{ $dmUtama['signifikan'] ? 'Selisih galat kedua pendekatan berbeda nyata pada taraf 5%.' : 'Selisih galat kedua pendekatan belum berbeda nyata pada taraf 5%.' }}
                    </p>
                </div>
            @endif
            @if ($hAwal && $hAkhir && $hAwal !== $hAkhir && is_numeric($adeUji('mds_dtw', $hAkhir)) && is_numeric($adeUji('fda_bfpca', $hAkhir)))
                <div class="pernyataan-baris">
                    <h3>Panjang horizon</h3>
                    @php $naik = $adeUji('mds_dtw', $hAkhir) > $adeUji('mds_dtw', $hAwal) && $adeUji('fda_bfpca', $hAkhir) > $adeUji('fda_bfpca', $hAwal); @endphp
                    <p>
                        Pada subset uji masing-masing, {{ $naik ? 'galat bertambah seiring panjang horizon.' : 'galat berubah menurut panjang horizon.' }}
                        Galat {{ $metode['mds_dtw']['nama'] }} {{ $naik ? 'naik' : 'berubah' }} dari
                        {{ Angka::desimal($adeUji('mds_dtw', $hAwal), 3) }} km pada {{ $hAwal }} menjadi {{ Angka::desimal($adeUji('mds_dtw', $hAkhir), 3) }} km pada {{ $hAkhir }}.
                        Galat {{ $metode['fda_bfpca']['nama'] }} {{ $naik ? 'naik' : 'berubah' }} dari {{ Angka::desimal($adeUji('fda_bfpca', $hAwal), 3) }} km menjadi {{ Angka::desimal($adeUji('fda_bfpca', $hAkhir), 3) }} km.
                    </p>
                </div>
            @endif
            @if ($cpaBersama && is_numeric(data_get($cpaBersama, 'mds_dtw.korelasi_DCPA')))
                <div class="pernyataan-baris">
                    <h3>Risiko tabrakan</h3>
                    <p>
                        Korelasi jarak terdekat hasil prediksi dengan jarak sebenarnya mencapai {{ Angka::desimal(data_get($cpaBersama, 'mds_dtw.korelasi_DCPA'), 3) }}
                        untuk {{ $metode['mds_dtw']['nama'] }}. Untuk {{ $metode['fda_bfpca']['nama'] }}, korelasinya {{ Angka::desimal(data_get($cpaBersama, 'fda_bfpca.korelasi_DCPA'), 3) }}.
                    </p>
                </div>
            @endif
        </div>
    </section>
@endsection

@if ($adaLintasanKlaster)
    @include('komponen.pustaka-peta')
@endif
@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/perbandingan.js')" defer></script>
@endpush
