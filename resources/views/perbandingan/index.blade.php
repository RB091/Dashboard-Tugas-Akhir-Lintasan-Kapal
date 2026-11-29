@extends('tata-letak.utama')

@section('judul', 'Perbandingan metode '.$koridor['nama'])

@php
    use App\Support\Angka;
    use App\Support\UjiStatistik;

    $kerangka = data_get($meta, 'kerangka', []);
    $tuning = $kerangka['horizon_tuning'] ?? '5 menit';
    $kunciMetode = array_keys($metode);
    $rentang = fn ($ci, $d = 4) => is_array($ci) && count($ci) === 2 ? Angka::desimal($ci[0], $d).' s.d. '.Angka::desimal($ci[1], $d) : Angka::KOSONG;
    $e = fn (string $m, string $jalur) => data_get($embedding, "{$m}.{$jalur}");
    $barisEmbedding = [
        ['Cara meringkas lintasan', fn ($m) => $metode[$m]['uraian']],
        ['Waktu komputasi', fn ($m) => Angka::durasi($e($m, 'waktu_detik'))],
        ['Klaster sebelum digabung', fn ($m) => Angka::bulat($e($m, 'awal.n_klaster'))],
        ['Batas anggota minimum', fn ($m) => Angka::bulat($e($m, 'min_anggota')).' lintasan'],
        ['Klaster akhir', fn ($m) => Angka::bulat($e($m, 'n_klaster') ?? $e($m, 'akhir.n_klaster'))],
        ['Lintasan yang dipindahkan saat penggabungan', fn ($m) => Angka::persen($e($m, 'akhir.dipindah_persen'), 1)],
        ['Porsi klaster terbesar', fn ($m) => Angka::persen($e($m, 'akhir.klaster_terbesar_persen'), 1)],
        ['Silhouette (makin tinggi makin baik)', fn ($m) => Angka::desimal($e($m, 'akhir.silhouette'), 3)],
        ['Davies-Bouldin (makin rendah makin baik)', fn ($m) => Angka::desimal($e($m, 'akhir.davies_bouldin'), 3)],
        ['DBCV (makin tinggi makin baik)', fn ($m) => Angka::desimal($e($m, 'akhir.DBCV'), 3)],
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
@endphp

@section('isi')
    <header class="kepala-baris kepala-laut">
        <div class="kepala-halaman">
            <p class="kicker">Panggung perbandingan interaktif {{ $koridor['nama'] }}</p>
            <h1>MDS-DTW vs FDA-BFPCA</h1>
            <p>
                Halaman ini membandingkan dua cara meringkas lintasan sebelum pengelompokan IDCMSA. Satu model MSIFE dilatih
                untuk tiap klaster dan tiap horizon. Model lalu diuji memprediksi {{ $daftarHorizon }} ke depan
                dari data berinterval {{ Angka::bulat(($kerangka['interval_s'] ?? 60) / 60) }} menit.
            </p>
        </div>
        <nav class="sakelar" aria-label="Pilih koridor">
            @foreach (config('msife.koridor') as $k => $atur)
                <a href="{{ route('perbandingan', $k) }}" aria-current="{{ $k === $kunci ? 'true' : 'false' }}">{{ $atur['nama'] }}</a>
            @endforeach
        </nav>
    </header>

    {{-- ================================================================ pemilih horizon global --}}
    <div class="panggung-horizon">
        <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.5rem">
            <span class="label-kecil">Horizon</span>
            <div class="sakelar" role="group" aria-label="Horizon prediksi untuk semua visual">
                @foreach ($horizon as $h)
                    <button type="button" data-horizon data-nilai="{{ $h }}" aria-pressed="{{ $h === $utama ? 'true' : 'false' }}">{{ ucfirst($h) }}</button>
                @endforeach
            </div>
        </div>
        <p class="kecil redup" aria-live="polite" id="keterangan-horizon">Semua visual di bawah mengikuti horizon terpilih ({{ $utama }}).</p>
    </div>

    {{-- ================================================================ panggung: KPI berpasangan --}}
    <section style="margin-top: 2.25rem" aria-labelledby="judul-panggung">
        <h2 id="judul-panggung" class="tersembunyi-visual">Ringkasan uji berpasangan per horizon</h2>
        @foreach ($horizon as $h)
            @php
                $b = data_get($pasangan, "horizon.{$h}.strata.bergerak");
                $fdaPersen = (float) data_get($b, 'fda_lebih_baik_persen', 0);
                $dm = UjiStatistik::dm($pasangan, $h);
            @endphp
            <div data-h-blok="{{ $h }}" class="{{ $aktif($h) }}">
                @if ($b)
                    <div class="kpi-deret">
                        <div class="kpi">
                            <p class="kpi-label"><span class="kunci w-fda_bfpca">ADE FDA-BFPCA</span></p>
                            <p class="kpi-angka">{{ Angka::desimal($b['ADE_fda'], 3) }}<small>km</small></p>
                            <p class="kpi-ket">kapal bergerak, {{ $h }}, lintasan uji bersama</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label"><span class="kunci w-mds_dtw">ADE MDS-DTW</span></p>
                            <p class="kpi-angka">{{ Angka::desimal($b['ADE_mds'], 3) }}<small>km</small></p>
                            <p class="kpi-ket">jendela dan titik awal identik</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Lintasan dimenangkan</p>
                            <p class="kpi-angka">{{ Angka::persen($fdaPersen > 50 ? $fdaPersen : 100 - $fdaPersen, 1) }}</p>
                            <p class="kpi-ket">dari {{ Angka::bulat($b['n_lintasan']) }} lintasan, {{ $fdaPersen > 50 ? 'FDA-BFPCA' : 'MDS-DTW' }} lebih akurat</p>
                        </div>
                        <div class="kpi">
                            <p class="kpi-label">Uji Diebold-Mariano</p>
                            @if ($dm)
                                <p class="kpi-angka"><small style="margin: 0 0.3rem 0 0">p</small>{{ Angka::nilaiP($dm['p']) }}</p>
                                <p class="kpi-ket">
                                    <span class="tanda {{ $dm['signifikan'] ? 'tanda-signifikan' : 'tanda-tidak' }}">{{ $dm['signifikan'] ? 'Signifikan' : 'Tidak signifikan' }}</span>
                                    <span class="num">DM = {{ Angka::desimal($dm['statistik'], 4) }}</span>.
                                    Galat {{ $namaMetode($dm['unggul']) }} lebih rendah.
                                </p>
                            @else
                                <p class="kpi-angka">{{ Angka::KOSONG }}</p>
                                <p class="kpi-ket">Notebook belum menguji horizon ini.</p>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="kosong">
                        <h3>Uji berpasangan {{ $h }} belum tersedia</h3>
                        <p>Hasil uji tiap pendekatan untuk horizon ini tetap ditampilkan di bagian berikutnya.</p>
                    </div>
                @endif
            </div>
        @endforeach
    </section>

    {{-- ================================================================ panggung: sebaran galat dan rasio menang/kalah --}}
    @if ($adaPasangan)
        <section class="bento" style="margin-top: 2.25rem" aria-label="Sebaran galat dan rasio menang kalah">
            <div class="panel span-7">
                <h3>Sebaran galat per lintasan</h3>
                <p>Setiap titik adalah ADE kapal bergerak pada satu lintasan uji bersama. Garis mendatar menunjukkan median. Garis putus menunjukkan kecepatan tetap pada jendela uji tiap pendekatan.</p>
                <div class="grafik grafik-tinggi"><canvas id="grafik-sebaran" role="img" aria-label="Sebaran ADE per lintasan untuk MDS-DTW dan FDA-BFPCA pada horizon terpilih"></canvas></div>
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
                    <div class="panel panel-rona {{ $aktif($h) }}" data-h-blok="{{ $h }}">
                        <h3>Rasio menang/kalah <span class="tanda tanda-netral" style="margin-left: 0.4rem">{{ $h }}</span></h3>
                        @if ($b)
                            <p>{{ Angka::bulat($b['n_lintasan']) }} lintasan, {{ Angka::bulat($b['n_jendela']) }} jendela bergerak.</p>
                            <div class="menang-kalah" role="img" aria-label="FDA-BFPCA unggul {{ Angka::persen($fdaPersen, 1) }} lintasan, MDS-DTW {{ Angka::persen(100 - $fdaPersen, 1) }}">
                                <span style="width: {{ round($fdaPersen, 2) }}%; background: var(--fda)"></span>
                                <span style="width: {{ round(100 - $fdaPersen, 2) }}%; background: var(--mds)"></span>
                            </div>
                            <div class="menang-kalah-ket">
                                <span class="kunci w-fda_bfpca">FDA-BFPCA {{ Angka::persen($fdaPersen, 1) }}</span>
                                <span class="kunci w-mds_dtw">MDS-DTW {{ Angka::persen(100 - $fdaPersen, 1) }}</span>
                            </div>
                            <div class="bar-banding" style="margin-top: 1.25rem">
                                @foreach ([['fda', 'FDA-BFPCA', $b['ADE_fda']], ['mds', 'MDS-DTW', $b['ADE_mds']], ['cv', 'CV (jendela FDA)', $cvFda], ['cv', 'CV (jendela MDS)', $cvMds]] as [$w, $nama, $v])
                                    <div class="bar-baris">
                                        <span class="kecil">{{ $nama }}</span>
                                        <span class="bar-jalur"><span class="bar-isi" style="--w: var(--{{ $w }}); width: {{ is_numeric($v) ? round($v / $maks * 100, 1) : 0 }}%; opacity: {{ $w === 'cv' ? 0.55 : 1 }}"></span></span>
                                        <span class="angka">{{ Angka::desimal($v, 3) }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <details class="rincian" style="margin-top: 1.1rem">
                                <summary>Detail uji statistik</summary>
                                <div class="rincian-isi">
                                    <dl class="fakta">
                                        <dt>Median selisih ADE, FDA-BFPCA dikurangi MDS-DTW</dt><dd>{{ Angka::desimal($b['median_selisih_ADE'], 4) }} km</dd>
                                        <dt>CI 95% selisih ADE</dt><dd>{{ $rentang($b['ci95_selisih_ADE_km'] ?? null) }} km</dd>
                                        <dt>FDE FDA-BFPCA / MDS-DTW</dt><dd>{{ Angka::desimal($b['FDE_fda'], 3) }} / {{ Angka::desimal($b['FDE_mds'], 3) }} km</dd>
                                        <dt>MDE FDA-BFPCA / MDS-DTW</dt><dd>{{ Angka::desimal($b['MDE_fda'], 3) }} / {{ Angka::desimal($b['MDE_mds'], 3) }} km</dd>
                                        @if ($s)
                                            <dt>ADE FDA-BFPCA / MDS-DTW, semua jendela</dt><dd>{{ Angka::desimal($s['ADE_fda'], 3) }} / {{ Angka::desimal($s['ADE_mds'], 3) }} km</dd>
                                        @endif
                                        @if ($dm)
                                            <dt>Statistik Diebold-Mariano</dt><dd>{{ Angka::desimal($dm['statistik'], 4) }}</dd>
                                            <dt>p Diebold-Mariano</dt><dd>{{ Angka::nilaiP($dm['p']) }}</dd>
                                        @endif
                                    </dl>
                                    <p class="panel-kaki">CV atau kecepatan tetap dihitung pada jendela uji tiap pendekatan, bukan hanya lintasan bersama.</p>
                                </div>
                            </details>
                        @else
                            <p class="redup">Belum tersedia untuk horizon ini.</p>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="panel span-6">
                <h3>ADE per lintasan, berpasangan</h3>
                <p>Titik di bawah diagonal berarti FDA-BFPCA lebih akurat pada lintasan itu.</p>
                <div class="grafik grafik-tinggi"><canvas id="grafik-sebar" role="img" aria-label="Diagram sebar ADE MDS-DTW terhadap ADE FDA-BFPCA per lintasan pada horizon terpilih"></canvas></div>
            </div>
            <div class="panel span-6">
                <h3>Galat tiap menit</h3>
                <p>Rata-rata galat jendela bergerak pada tiap menit ke depan. Kurva memakai model horizon terpilih dan data uji tiap pendekatan.</p>
                <div class="grafik grafik-tinggi"><canvas id="grafik-kurva" role="img" aria-label="Galat rata-rata tiap menit untuk horizon terpilih"></canvas></div>
            </div>
        </section>
    @endif

    {{-- ================================================================ skema perbedaan --}}
    <section class="bagian" aria-labelledby="judul-skema">
        <p class="kicker">Cara meringkas lintasan</p>
        <h2 id="judul-skema">Deret waktu atau fungsi kontinu</h2>
        <p>Keduanya mengubah setiap lintasan menjadi satu titik dua dimensi sebagai masukan IDCMSA. Perbedaannya ada pada cara mengukur kemiripan bentuk lintasan.</p>
        <div class="skema">
            <div class="skema-sisi" style="--w: var(--mds)">
                <h3>MDS-DTW</h3>
                <svg viewBox="0 0 360 130" role="img" aria-label="Skema MDS-DTW: dua lintasan disejajarkan dengan dynamic time warping, matriks jarak, lalu MDS dua dimensi">
                    <polyline points="10,40 50,30 90,42 130,28 170,36" fill="none" stroke="#c0392b" stroke-width="2.5"/>
                    <polyline points="10,90 40,80 80,95 120,78 170,88" fill="none" stroke="#1f4e79" stroke-width="2.5"/>
                    @foreach ([[10, 40, 10, 90], [50, 30, 40, 80], [90, 42, 80, 95], [130, 28, 120, 78], [170, 36, 170, 88]] as [$x1, $y1, $x2, $y2])
                        <line x1="{{ $x1 }}" y1="{{ $y1 }}" x2="{{ $x2 }}" y2="{{ $y2 }}" stroke="#94a3b8" stroke-dasharray="3 3"/>
                    @endforeach
                    <text x="195" y="22" font-size="11" fill="#475569">matriks jarak n × n</text>
                    @for ($i = 0; $i < 5; $i++) @for ($j = 0; $j < 5; $j++)
                        <rect x="{{ 200 + $j * 14 }}" y="{{ 32 + $i * 14 }}" width="12" height="12" rx="2" fill="#c0392b" fill-opacity="{{ $i === $j ? 0.06 : round(0.15 + (($i * 7 + $j * 3) % 10) / 14, 2) }}"/>
                    @endfor @endfor
                    <text x="290" y="70" font-size="18" fill="#94a3b8">→</text>
                    @foreach ([[318, 50], [330, 64], [342, 46], [325, 92], [345, 88]] as [$x, $y])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="4" fill="#c0392b"/>
                    @endforeach
                </svg>
                <ol>
                    <li>Lintasan diproyeksikan ke UTM, lalu tiap pasangan disejajarkan dengan Dynamic Time Warping.</li>
                    <li>Matriks jarak {{ Angka::bulat(data_get($embedding, 'mds_dtw.parameter.pasangan_dtw')) }} pasangan diringkas MDS klasik ke dua dimensi.</li>
                    <li>Perhitungan DTW memakan waktu {{ Angka::durasi(data_get($embedding, 'mds_dtw.waktu_detik')) }}. Biayanya tumbuh kuadratik terhadap jumlah lintasan.</li>
                </ol>
            </div>
            <div class="skema-sisi" style="--w: var(--fda)">
                <h3>FDA-BFPCA</h3>
                <svg viewBox="0 0 360 130" role="img" aria-label="Skema FDA-BFPCA: lintasan dimuluskan B-spline menjadi fungsi kontinu, komponen utama fungsional, lalu skor dua dimensi">
                    <path d="M10 80 C 50 20, 90 110, 130 50 S 170 60, 180 55" fill="none" stroke="#1b7f6e" stroke-width="2.5"/>
                    @foreach ([[10, 80], [38, 48], [64, 66], [96, 74], [130, 50], [160, 58], [180, 55]] as [$x, $y])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="3" fill="#fff" stroke="#1b7f6e" stroke-width="1.5"/>
                    @endforeach
                    <text x="195" y="22" font-size="11" fill="#475569">komponen utama fungsional</text>
                    <path d="M200 70 C 220 40, 240 40, 270 70" fill="none" stroke="#1b7f6e" stroke-width="2"/>
                    <path d="M200 90 C 225 105, 250 75, 270 92" fill="none" stroke="#1b7f6e" stroke-width="2" stroke-opacity="0.5"/>
                    <text x="290" y="70" font-size="18" fill="#94a3b8">→</text>
                    @foreach ([[318, 52], [334, 60], [344, 44], [322, 90], [342, 96]] as [$x, $y])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="4" fill="#1b7f6e"/>
                    @endforeach
                </svg>
                <ol>
                    <li>Tiap lintasan dimuluskan dengan basis B-spline menjadi kurva kontinu x(t), y(t).</li>
                    <li>Bivariate functional PCA meringkas kurva itu. Dua komponen pertama menjelaskan {{ Angka::persen(data_get($embedding, 'fda_bfpca.variansi_2_komponen'), 1) }} variansi.</li>
                    <li>Prosesnya memakan waktu {{ Angka::durasi(data_get($embedding, 'fda_bfpca.waktu_detik')) }}. Biayanya tumbuh linear terhadap jumlah lintasan.</li>
                </ol>
            </div>
        </div>
    </section>

    {{-- ================================================================ hasil uji per horizon --}}
    <section class="bagian" aria-labelledby="judul-uji">
        <p class="kicker">Data uji tiap pendekatan</p>
        <h2 id="judul-uji">Hasil pada data uji tiap horizon</h2>
        <p>
            Tiap pendekatan diuji pada subset ujinya sendiri, yaitu 10% lintasan per klaster. Jendela bergeser sejauh
            horizon sehingga tidak tumpang tindih. Kapal disebut bergerak bila berpindah minimal
            {{ Angka::bulat($kerangka['ambang_gerak_m_per_menit'] ?? 50) }} m per menit horizon.
        </p>

        @if ($adaUji)
            <div class="bento">
                <div class="panel span-7">
                    <div class="kepala-baris" style="margin-bottom: 0.85rem">
                        <h3>Galat kapal bergerak menurut horizon</h3>
                        <div class="sakelar sakelar-kecil" role="group" aria-label="Metrik galat">
                            <button type="button" data-horizon-metrik="ADE_km" aria-pressed="true">ADE</button>
                            <button type="button" data-horizon-metrik="FDE_km" aria-pressed="false">FDE</button>
                            <button type="button" data-horizon-metrik="MDE_km" aria-pressed="false">MDE</button>
                        </div>
                    </div>
                    <div class="grafik grafik-tinggi"><canvas id="grafik-horizon" role="img" aria-label="Galat kapal bergerak kedua pendekatan dan kecepatan tetap menurut horizon"></canvas></div>
                    <p class="panel-kaki">
                        ADE adalah rata-rata galat sepanjang horizon. FDE adalah galat di menit terakhir. MDE adalah galat terbesar
                        dalam satu jendela. Garis putus abu-ungu adalah kecepatan tetap pada jendela uji yang sama.
                    </p>
                </div>

                <div class="span-5" style="min-width: 0">
                    <h3>CI 95% bootstrap, kapal bergerak</h3>
                    <p class="kecil redup" style="margin: 0.2rem 0 0.75rem">Resampling dilakukan per lintasan sebanyak {{ Angka::bulat($kerangka['n_bootstrap'] ?? 2000) }} ulangan, sama seperti <code>ci_bootstrap()</code> di notebook.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat">
                            <thead>
                            <tr><th>Horizon</th><th>Pendekatan</th><th class="angka">ADE (km)</th><th class="angka">CI 95% ADE</th><th class="angka">CI selisih model dan CV</th></tr>
                            </thead>
                            <tbody>
                            @foreach ($horizon as $h)
                                @foreach ($kunciMetode as $m)
                                    @php
                                        $u = data_get($model, "{$m}.uji.{$h}");
                                        $ciCv = data_get($u, 'ci95_selisih_model_cv');
                                    @endphp
                                    @continue(! $u)
                                    <tr class="{{ $sorot($h) }}" data-h-baris="{{ $h }}">
                                        @if ($loop->first) <th rowspan="{{ count($kunciMetode) }}">{{ $h }}</th> @endif
                                        <td><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span></td>
                                        <td class="angka">@desimal(data_get($u, 'metrik.bergerak.model.ADE_km'), 4)</td>
                                        <td class="angka">{{ $rentang(data_get($u, 'ci95_ADE_bergerak')) }}</td>
                                        <td class="angka">{{ $rentang($ciCv) }}{{ is_array($ciCv) && $ciCv[0] < 0 && $ciCv[1] > 0 ? ' *' : '' }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki">Selisih positif berarti model lebih buruk daripada kecepatan tetap. Tanda * berarti selang memuat nol, jadi keduanya tidak berbeda nyata.</p>

                    @foreach ($horizon as $h)
                        <div data-h-blok="{{ $h }}" class="{{ $aktif($h) }}" style="margin-top: 1.5rem">
                            <h3>ADE model dan dua acuan <span class="tanda tanda-netral" style="margin-left: 0.4rem">{{ $h }}</span></h3>
                            <div class="gulir" style="margin-top: 0.6rem">
                                <table class="tabel tabel-rapat">
                                    <thead><tr><th>Pendekatan</th><th class="angka">Model</th><th class="angka">Kec. tetap</th><th class="angka">Diam</th></tr></thead>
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
            </div>
        @else
            <div class="kosong"><h3>Belum ada hasil uji</h3><p>Impor hasil ekspor notebook di halaman Data notebook.</p></div>
        @endif
    </section>

    {{-- ================================================================ per klaster dan haluan --}}
    @if ($adaUji)
        <section class="bagian" aria-labelledby="judul-klaster-uji">
            <p class="kicker">Mengikuti horizon terpilih</p>
            <h2 id="judul-klaster-uji">Per klaster dan kondisi haluan</h2>
            <p>Bagian ini menampilkan ADE jendela bergerak untuk tiap model klaster. Setelah itu galat dipilah menurut perubahan haluan kapal sepanjang horizon.</p>
            @foreach ($horizon as $h)
                <div class="kisi kisi-2 rata-atas {{ $aktif($h) }}" data-h-blok="{{ $h }}">
                    @foreach ($kunciMetode as $m)
                        @php
                            $pk = collect(data_get($model, "{$m}.per_klaster.{$h}", []));
                            $maks = max($pk->max('ADE_km_bergerak') ?? 0, 0.0001);
                        @endphp
                        <div class="panel">
                            <h3><span class="kunci w-{{ $m }}">{{ $metode[$m]['nama'] }}</span> per klaster <span class="tanda tanda-netral" style="margin-left: 0.4rem">{{ $h }}</span></h3>
                            @if ($pk->isEmpty())
                                <p class="redup">Belum ada data.</p>
                            @else
                                <div class="gulir" style="margin-top: 0.75rem">
                                    <table class="tabel tabel-rapat">
                                        <thead>
                                        <tr><th class="angka">Klaster</th><th class="angka">Lintasan uji</th><th class="angka">Jendela bergerak</th><th class="angka">Epoch</th><th>ADE bergerak (km)</th></tr>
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
                <div class="panel">
                    <h3>Lurus dan manuver</h3>
                    <p>
                        Fungsi <code>kategori_haluan()</code> menyebut jendela lurus bila total perubahan arah sepanjang horizon di bawah
                        {{ Angka::bulat(data_get($kerangka, 'haluan_deg.lurus', 5)) }}°. Jendela disebut manuver bila perubahannya minimal
                        {{ Angka::bulat(data_get($kerangka, 'haluan_deg.manuver', 30)) }}°. ADE dalam km dan baris horizon terpilih disorot.
                    </p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat">
                            <thead>
                            <tr>
                                <th rowspan="2">Horizon</th><th rowspan="2">Kondisi</th>
                                @foreach ($metode as $m => $atur) <th colspan="4" class="angka">{{ $atur['nama'] }}</th> @endforeach
                            </tr>
                            <tr>
                                @foreach ($metode as $m => $atur)
                                    <th class="angka">Jendela</th><th class="angka">Model</th><th class="angka">CV</th><th class="angka">Model unggul</th>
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
                        Kolom model unggul berisi persentase jendela dengan ADE model lebih kecil daripada kecepatan tetap. Saat kapal lurus,
                        kecepatan tetap hampir selalu lebih baik. Keunggulan model baru terlihat pada manuver.
                    </p>
                </div>
            @endif
        </section>
    @endif

    {{-- ================================================================ uji berpasangan semua horizon --}}
    <section class="bagian" aria-labelledby="judul-pasangan">
        <p class="kicker">Lintasan uji bersama</p>
        <h2 id="judul-pasangan">Uji berpasangan pada lintasan yang sama</h2>
        @if ($adaPasangan)
            @php $pu = data_get($pasangan, "horizon.{$utama}"); @endphp
            <p>
                Sebanyak @angka(data_get($pu, 'lintasan_bersama')) lintasan masuk subset uji kedua pendekatan sekaligus. Pada tiap horizon,
                jendela kedua pendekatan berawal di titik yang sama{{ data_get($pu, 'titik_awal_identik') === false ? ', meski tidak semua titik awal identik' : '' }}.
                Signifikansi selisihnya diuji dengan Diebold-Mariano pada ADE per lintasan. Baris horizon terpilih disorot.
            </p>

            <div class="panel">
                <div class="gulir">
                    <table class="tabel tabel-rapat">
                        <thead>
                        <tr>
                            <th>Horizon</th><th class="angka">Lintasan</th><th class="angka">Jendela</th>
                            <th class="angka">ADE MDS-DTW</th><th class="angka">ADE FDA-BFPCA</th>
                            <th class="angka">FDA lebih kecil</th><th class="angka">Median selisih</th>
                            <th class="angka">CI 95% selisih</th>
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
                    ADE dalam km. Angka tebal menandai galat rata-rata yang lebih kecil. Kolom "FDA lebih kecil" berisi persentase lintasan
                    dengan ADE FDA-BFPCA lebih kecil. Selisih dihitung sebagai FDA-BFPCA dikurangi MDS-DTW, jadi nilai negatif berarti
                    FDA-BFPCA lebih akurat. CI selisih berasal dari bootstrap per lintasan.
                    Rata-rata dan mayoritas lintasan bisa menunjuk arah berbeda bila segelintir lintasan bergalat besar mendominasi rata-rata.
                </p>
            </div>
            <div class="panel" style="margin-top: 1.5rem" aria-labelledby="judul-dm">
                <div class="kepala-baris" style="margin-bottom: 0.6rem">
                    <h3 id="judul-dm">Uji Diebold-Mariano</h3>
                    <span class="tanda tanda-netral">Uji statistik tahap 2</span>
                </div>
                <div class="dm-penjelasan">
                    <p>
                        Uji Diebold-Mariano menguji secara formal apakah galat prediksi dua model peramalan berbeda nyata.
                        Variansi uji ini dihitung dari autokovarians selisih galat sampai lag h dikurangi satu.
                    </p>
                    <p>
                        Notebook menerapkannya pada ADE per lintasan kapal bergerak dengan h = {{ $aturDm['h'] }}{{ $aturDm['hln'] ? ' dan koreksi Harvey-Leybourne-Newbold (HLN) untuk sampel kecil' : '' }}.
                        Statistik positif berarti galat MDS-DTW lebih besar.
                    </p>
                </div>
                <div class="gulir" style="margin-top: 1rem">
                    <table class="tabel tabel-rapat">
                        <thead>
                        <tr>
                            <th>Horizon</th><th class="angka">Lintasan</th><th class="angka">Jendela bergerak</th>
                            <th class="angka">Statistik DM</th><th class="angka">p</th><th>Status α 0,05</th><th>Galat lebih rendah</th>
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
                                    <td class="redup">{{ Angka::KOSONG }}</td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="panel-kaki">
                    Uji dua sisi pada taraf α 0,05. Status signifikan berarti galat kedua model berbeda nyata.
                    @if ($horizonDm->count() < count($horizon))
                        Notebook baru menjalankan uji DM untuk horizon {{ $horizonDm->isEmpty() ? 'mana pun' : $horizonDm->implode(', ') }}.
                        Horizon lain terisi setelah sel ekspor dijalankan ulang.
                    @endif
                </p>
            </div>
            <div style="margin-top: 1.5rem">
                @include('perbandingan.uji-ks', ['ks' => data_get($pasangan, 'uji_ks')])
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
                <div style="margin-top: 1.5rem">@include('perbandingan.uji-ks', ['ks' => data_get($pasangan, 'uji_ks')])</div>
            @endif
        @endif
    </section>

    {{-- ================================================================ embedding dan klaster --}}
    <section class="bagian" aria-labelledby="judul-embedding">
        <p class="kicker">IDCMSA</p>
        <h2 id="judul-embedding">Embedding dan pengelompokan</h2>
        <p>Embedding {{ $koridor['nama'] }} dibangun dari @angka(data_get($embedding, 'mds_dtw.n_lintasan') ?? data_get($embedding, 'fda_bfpca.n_lintasan')) lintasan.</p>

        @if ($embedding)
            <div class="gulir">
                <table class="tabel">
                    <thead>
                    <tr>
                        <th>Ukuran</th>
                        @foreach ($metode as $m => $atur)
                            <th><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>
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
                Pengelompokan IDCMSA menghasilkan banyak klaster kecil. Klaster di bawah batas anggota minimum digabungkan
                ke klaster terdekat. Waktu MDS-DTW hanya mencakup perhitungan DTW, belum termasuk langkah MDS.
            </p>

            <div class="bento" style="margin-top: 1.5rem">
                <div class="panel span-7">
                    <h3>Ukuran klaster</h3>
                    <p>Porsi lintasan di tiap klaster, diurutkan dari yang terbesar.</p>
                    <div class="grafik"><canvas id="grafik-klaster" role="img" aria-label="Porsi lintasan per klaster untuk kedua pendekatan"></canvas></div>
                </div>
                <div class="panel span-5">
                    <h3>Pengaruh batas anggota minimum</h3>
                    <p>Jumlah klaster akhir bila batasnya diubah. Titik besar adalah batas yang dipakai.</p>
                    <div class="grafik"><canvas id="grafik-min-anggota" role="img" aria-label="Jumlah klaster akhir menurut batas anggota minimum"></canvas></div>
                </div>
                <div class="panel span-6">
                    <h3>Silhouette menurut batas anggota minimum</h3>
                    <p>Kualitas pemisahan klaster untuk tiap pilihan batas.</p>
                    <div class="grafik grafik-pendek"><canvas id="grafik-silhouette" role="img" aria-label="Silhouette menurut batas anggota minimum"></canvas></div>
                </div>
                <div class="panel span-6">
                    <h3>Variansi tiap komponen fungsional</h3>
                    <p>Grafik ini khusus FDA-BFPCA. Dua komponen pertama dipakai sebagai koordinat embedding.</p>
                    <div class="grafik grafik-pendek"><canvas id="grafik-variansi" role="img" aria-label="Persentase variansi tiap komponen utama fungsional"></canvas></div>
                </div>
            </div>

            @if ($adaLintasanKlaster)
                <div class="panel" style="margin-top: 1.5rem">
                    <div class="kepala-baris" style="margin-bottom: 0.85rem">
                        <div>
                            <h3>Lintasan per klaster</h3>
                            <p class="kecil redup">Cuplikan lintasan dari ekspor notebook, diwarnai menurut klaster.</p>
                        </div>
                        <div class="sakelar sakelar-kecil" role="group" aria-label="Pendekatan">
                            @foreach ($metode as $m => $atur)
                                <button type="button" data-klaster-metode="{{ $m }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $atur['nama'] }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="peta" id="peta-klaster" tabindex="0" role="application" aria-label="Peta lintasan per klaster"></div>
                    <div class="legenda" id="legenda-klaster" style="margin-top: 1rem"></div>
                </div>
            @endif
        @else
            <div class="kosong"><h3>Data embedding belum ada</h3><p>Impor hasil ekspor notebook di halaman Data notebook.</p></div>
        @endif
    </section>

    {{-- ================================================================ pemilihan konfigurasi --}}
    <section class="bagian" aria-labelledby="judul-konfigurasi">
        <p class="kicker">Pelatihan</p>
        <h2 id="judul-konfigurasi">Pemilihan konfigurasi model</h2>
        <p>
            Empat konfigurasi dilatih untuk horizon {{ $tuning }} lalu dinilai pada data validasi. Yang dipilih adalah konfigurasi
            dengan ADE kapal bergerak terkecil. Setelah itu stride jendela latih dipilih, dan konfigurasi terpilih dilatih ulang
            untuk tiap horizon, yaitu {{ $daftarHorizon }}.
        </p>

        @if ($namaKandidat->isNotEmpty())
            <div class="bento">
                <div class="panel span-7">
                    <div class="grafik"><canvas id="grafik-kandidat" role="img" aria-label="ADE validasi kapal bergerak tiap konfigurasi model untuk kedua pendekatan, skala logaritmik"></canvas></div>
                    <p class="panel-kaki">Grafik menampilkan ADE validasi kapal bergerak pada horizon {{ $tuning }}. Skalanya logaritmik karena galat optimizer ASGD jauh lebih besar daripada Adam.</p>
                </div>
                <div class="span-5" style="min-width: 0">
                    <div class="gulir">
                        <table class="tabel tabel-rapat">
                            <thead>
                            <tr>
                                <th rowspan="2">Konfigurasi</th>
                                @foreach ($metode as $m => $atur) <th colspan="2" class="angka">{{ $atur['nama'] }}</th> @endforeach
                            </tr>
                            <tr>
                                @foreach ($metode as $m => $atur) <th class="angka">semua</th><th class="angka">bergerak</th> @endforeach
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($namaKandidat as $nama)
                                <tr>
                                    <th>
                                        {{ $nama }}
                                        @if (collect($model)->contains(fn ($m) => data_get($m, 'terpilih') === $nama))
                                            <span class="tanda tanda-aktif">dipilih</span>
                                        @endif
                                    </th>
                                    @foreach ($kunciMetode as $m)
                                        @php $p = collect(data_get($model, "{$m}.kandidat", []))->firstWhere('nama', $nama); @endphp
                                        <td class="angka">@desimal($p['ADE_val'] ?? null, 4)</td>
                                        <td class="angka {{ $p && data_get($model, "{$m}.terpilih") === $nama ? 'unggul' : '' }}">@desimal($p['ADE_val_bergerak'] ?? null, 4)</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki">
                        ADE validasi dalam km. Semua konfigurasi memakai hidden size {{ data_get($model, 'mds_dtw.kandidat.0.hidden_size', 8) }},
                        laju belajar {{ Angka::desimal(data_get($model, 'mds_dtw.kandidat.0.lr', 0.001), 3) }}, dan konteks {{ $kerangka['panjang_sekuens'] ?? 6 }} titik
                        atau {{ Angka::bulat(($kerangka['panjang_sekuens'] ?? 6) * ($kerangka['interval_s'] ?? 60) / 60) }} menit.
                    </p>
                </div>

                <div class="span-6" style="min-width: 0">
                    <h3>Stride jendela latih</h3>
                    <p class="kecil redup" style="margin: 0.2rem 0 0.75rem">
                        Dipilih stride terbesar yang ADE validasi bergeraknya masih dalam 2% dari yang terbaik.
                    </p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat">
                            <thead>
                            <tr>
                                <th class="angka" rowspan="2">Stride</th>
                                @foreach ($metode as $m => $atur) <th colspan="2" class="angka">{{ $atur['nama'] }}</th> @endforeach
                            </tr>
                            <tr>
                                @foreach ($metode as $m => $atur) <th class="angka">Sekuens latih</th><th class="angka">ADE bergerak</th> @endforeach
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($stride as $s)
                                <tr>
                                    <th class="angka">{{ $s }}</th>
                                    @foreach ($kunciMetode as $m)
                                        @php
                                            $r = collect(data_get($model, "{$m}.stride", []))->firstWhere('langkah_jendela', $s);
                                            $dipilih = (int) data_get($model, "{$m}.stride_terpilih") === $s;
                                        @endphp
                                        <td class="angka">@angka($r['n_sekuens_latih'] ?? null)</td>
                                        <td class="angka {{ $dipilih ? 'unggul' : '' }}">@desimal($r['ADE_val_bergerak'] ?? null, 4){{ $dipilih ? ' ✓' : '' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki">
                        Stride terpilih adalah
                        @foreach ($kunciMetode as $m)
                            {{ data_get($model, "{$m}.stride_terpilih") ?? Angka::KOSONG }} untuk {{ $metode[$m]['nama'] }}{{ $loop->last ? '.' : ($loop->remaining === 1 ? ' dan' : ',') }}
                        @endforeach
                        Epoch kandidat dikalikan stride agar jumlah langkah optimasinya setara.
                    </p>
                </div>
                <div class="span-6" style="min-width: 0">
                    <h3>Validasi tiap horizon</h3>
                    <p class="kecil redup" style="margin: 0.2rem 0 0.75rem">Konfigurasi dan stride terpilih dilatih terpisah untuk tiap horizon. Tabel berisi ADE dan FDE validasi kapal bergerak dalam km.</p>
                    <div class="gulir">
                        <table class="tabel tabel-rapat">
                            <thead>
                            <tr>
                                <th rowspan="2">Horizon</th>
                                @foreach ($metode as $m => $atur) <th colspan="2" class="angka">{{ $atur['nama'] }}</th> @endforeach
                            </tr>
                            <tr>
                                @foreach ($metode as $m => $atur) <th class="angka">ADE</th><th class="angka">FDE</th> @endforeach
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($horizon as $h)
                                <tr class="{{ $sorot($h) }}" data-h-baris="{{ $h }}">
                                    <th>{{ $h }}</th>
                                    @foreach ($kunciMetode as $m)
                                        @php $r = collect(data_get($model, "{$m}.horizon", []))->firstWhere('nama', "msife {$h}"); @endphp
                                        <td class="angka">@desimal($r['ADE_val_bergerak'] ?? null, 4)</td>
                                        <td class="angka">@desimal($r['FDE_val_bergerak'] ?? null, 4)</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @else
            <div class="kosong"><h3>Belum ada data pemilihan konfigurasi</h3><p>Impor hasil ekspor notebook di halaman Data notebook.</p></div>
        @endif
    </section>

    {{-- ================================================================ CPA --}}
    @if ($cpa || $cpaBersama)
        <section class="bagian" aria-labelledby="judul-cpa">
            <p class="kicker">Penerapan horizon {{ $utama }}</p>
            <h2 id="judul-cpa">Peringatan jarak terdekat antarkapal</h2>
            <p>
                Posisi prediksi {{ $utama }} dipakai untuk menghitung jarak terdekat (DCPA) dan waktunya (TCPA). Perhitungan berlaku
                untuk pasangan kapal yang aktif pada waktu acuan yang sama. Pasangan disebut berisiko bila DCPA di bawah
                {{ Angka::bulat(data_get($cpaBersama, 'ambang_dcpa_m') ?? data_get($cpa, 'mds_dtw.ambang_dcpa_m', 500)) }} m.
                Hasil dari prediksi lalu dibandingkan dengan hasil dari posisi asli. Pasangan "mendekat" adalah pasangan yang TCPA aslinya positif.
            </p>

            @php
                $barisCpa = [
                    ['Pasangan kapal', 'n_pasangan', fn ($v) => Angka::bulat($v)],
                    ['Galat DCPA rata-rata (m)', 'galat_DCPA_mean_m', fn ($v) => Angka::desimal($v, 1)],
                    ['Galat DCPA median (m)', 'galat_DCPA_median_m', fn ($v) => Angka::desimal($v, 1)],
                    ['Korelasi DCPA prediksi dan asli', 'korelasi_DCPA', fn ($v) => Angka::desimal($v, 3)],
                    ['Pasangan mendekat', 'n_pasangan_mendekat', fn ($v) => Angka::bulat($v)],
                    ['Galat DCPA rata-rata, mendekat (m)', 'galat_DCPA_mean_m_mendekat', fn ($v) => Angka::desimal($v, 1)],
                    ['Galat DCPA median, mendekat (m)', 'galat_DCPA_median_m_mendekat', fn ($v) => Angka::desimal($v, 1)],
                    ['Galat TCPA rata-rata, CPA di dalam horizon (detik)', 'galat_TCPA_mean_s_dalam_horizon', fn ($v) => Angka::desimal($v, 1)],
                    ['Peringatan benar / palsu / terlewat', null, fn ($c) => Angka::bulat(data_get($c, 'risiko_TP')).' / '.Angka::bulat(data_get($c, 'risiko_FP')).' / '.Angka::bulat(data_get($c, 'risiko_FN'))],
                    ['Presisi peringatan', 'presisi_risiko', fn ($v) => Angka::persen(is_numeric($v) ? $v * 100 : null, 1)],
                    ['Recall peringatan', 'recall_risiko', fn ($v) => Angka::persen(is_numeric($v) ? $v * 100 : null, 1)],
                ];
                $nilaiCpa = fn ($c, $kunciCpa, $f) => $c ? ($kunciCpa === null ? $f($c) : $f(data_get($c, $kunciCpa))) : Angka::KOSONG;
            @endphp

            <div class="kisi kisi-2 rata-atas">
                @if ($cpaBersama)
                    <div>
                        <h3>Lintasan uji bersama</h3>
                        <p class="kecil redup" style="margin: 0.2rem 0 0.75rem">
                            Kedua pendekatan dinilai pada @angka(data_get($cpaBersama, 'n_lintasan')) lintasan uji yang sama dengan pasangan kapal
                            berjarak sampai {{ Angka::desimal(data_get($cpaBersama, 'radius_km', 5), 0) }} km. Inilah perbandingan CPA yang setara.
                        </p>
                        <div class="gulir">
                            <table class="tabel tabel-rapat">
                                <thead><tr><th>Ukuran</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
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
                    <div>
                        <h3>Seluruh subset uji tiap pendekatan</h3>
                        <p class="kecil redup" style="margin: 0.2rem 0 0.75rem">
                            Tiap pendekatan dinilai pada subset ujinya sendiri dengan pasangan kapal berjarak sampai
                            {{ Angka::desimal(data_get($cpa, 'mds_dtw.jarak_maks_km', 3), 0) }} km. Jumlah pasangannya berbeda, jadi angka
                            di tabel ini tidak untuk dibandingkan langsung.
                        </p>
                        <div class="gulir">
                            <table class="tabel tabel-rapat">
                                <thead><tr><th>Ukuran</th>@foreach ($metode as $m => $atur)<th class="angka"><span class="kunci w-{{ $m }}">{{ $atur['nama'] }}</span></th>@endforeach</tr></thead>
                                <tbody>
                                <tr>
                                    <th>Waktu acuan / jendela kapal</th>
                                    @foreach ($kunciMetode as $m)
                                        <td class="angka">@angka(data_get($cpa, "{$m}.n_waktu_acuan")) / @angka(data_get($cpa, "{$m}.n_jendela_kapal"))</td>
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
        </section>
    @endif
@endsection

@if ($adaLintasanKlaster)
    @include('komponen.pustaka-peta')
@endif
@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/perbandingan.js')" defer></script>
@endpush
