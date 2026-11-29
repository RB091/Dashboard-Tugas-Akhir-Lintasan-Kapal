@extends('tata-letak.utama')

@section('judul', 'Koridor')

@php
    use App\Support\Angka;
    use App\Support\StatistikKoridor;

    $periode = data_get($meta, 'periode', []);
    $baris = [
        ['Titik AIS di dalam batas koridor', fn ($k) => Angka::bulat(data_get($k, 'mentah.titik'))],
        ['Kapal (MMSI unik)', fn ($k) => Angka::bulat(data_get($k, 'mentah.mmsi'))],
        ['Kapal bertransponder kelas A', fn ($k) => Angka::bulat(data_get($k, 'kelas_kapal.A'))],
        ['Kapal bertransponder kelas B', fn ($k) => Angka::bulat(data_get($k, 'kelas_kapal.B'))],
        ['Rata-rata jeda pelaporan kelas A', fn ($k) => Angka::desimal(data_get($k, 'jeda.A.rata_menit'), 1).' menit'],
        ['Rata-rata jeda pelaporan kelas B', fn ($k) => Angka::desimal(data_get($k, 'jeda.B.rata_menit'), 1).' menit'],
        ['Titik diam (SOG di bawah 0,5 knot)', fn ($k) => Angka::persen(data_get($k, 'sog.diam_persen'), 1)],
        ['Median SOG saat bergerak', fn ($k) => Angka::desimal(data_get($k, 'sog.median_bergerak_kn'), 1).' knot'],
        ['Persentil 95 SOG saat bergerak', fn ($k) => Angka::desimal(data_get($k, 'sog.p95_bergerak_kn'), 1).' knot'],
        ['Median rentang keberadaan kapal', fn ($k) => Angka::desimal(data_get($k, 'keberadaan.median_rentang_hari'), 2).' hari'],
        ['Kapal yang berada lebih dari 7 hari', fn ($k) => Angka::persen(data_get($k, 'keberadaan.lebih_7_hari_persen'), 1)],
        ['Keterarahan COG saat bergerak (R)', fn ($k) => Angka::desimal(data_get($k, 'cog_aksial.bergerak.R'), 2)
            .', sumbu '.Angka::bulat(data_get($k, 'cog_aksial.bergerak.sumbu_deg')).'°'],
    ];
    $tahap = collect($koridor)->map(fn ($k) => collect(data_get($k, 'praproses', []))->keyBy('kunci'));
    $urutanTahap = $tahap->first()?->keys() ?? collect();
    $kunciAwal = array_key_first($koridor);
    $warnaKelompok = ['Bergerak' => 'var(--bergerak)', 'Olah gerak terbatas' => '#b8860b', 'Diam' => 'var(--hilang)', 'Cadangan/tak terdefinisi' => 'var(--konteks)'];
    $tab = [
        'peta' => 'Peta & kepadatan koridor',
        'kualitas' => 'Kualitas data & pola missing',
        'kelas' => 'Kelas AIS & MMSI ganda',
        'navstatus' => 'Navstatus & SMI',
    ];
@endphp

@section('isi')
    @php $konteks = config('konteks'); @endphp
    <header class="kepala-halaman kepala-laut">
        <p class="kicker">Penjelajah spasial dan EDA</p>
        <h1>Karakteristik koridor</h1>
        <p>
            {{ implode(' ', $konteks['alasan']['kalimat']) }}
            @if ($periode)
                Data AIS mencakup {{ \Illuminate\Support\Carbon::parse($periode['mulai'])->translatedFormat('j F Y') }}
                sampai {{ \Illuminate\Support\Carbon::parse($periode['selesai'])->translatedFormat('j F Y') }}.
            @endif
        </p>
    </header>

    {{-- ================================================================ profil perairan --}}
    <section class="bagian" aria-labelledby="judul-profil-perairan" style="border-top: 0; padding-top: 0; margin-top: 2.5rem">
        <h2 id="judul-profil-perairan" class="tersembunyi-visual">Profil kedua perairan</h2>
        <div class="kisi kisi-2 rata-atas">
            @foreach ($koridor as $kunci => $k)
                @php
                    $r = $k['ringkas'];
                    $p = $konteks['koridor'][$kunci] ?? null;
                @endphp
                <article class="profil" style="--w: {{ $k['warna'] }}" aria-labelledby="profil-{{ $kunci }}">
                    <div class="profil-kepala">
                        <h3 id="profil-{{ $kunci }}">{{ $k['nama'] }}</h3>
                        @if ($p) <span class="tanda tanda-netral">{{ $p['regulasi_singkat'] }}</span> @endif
                    </div>

                    <dl class="statistik-eda" aria-label="Data AIS {{ $k['nama'] }}">
                        <div><dt>titik AIS</dt><dd>{{ Angka::desimal($r['titik_juta'], 2) }} Jt</dd></div>
                        <div><dt>kapal unik</dt><dd>{{ Angka::bulat($r['mmsi']) }}</dd></div>
                        @if ($loop->first)
                            <div><dt>kapal Kelas A</dt><dd>{{ Angka::persen($r['kapal_a_persen'], 1) }}</dd></div>
                        @else
                            <div><dt>kapal Kelas B</dt><dd>{{ Angka::persen($r['kapal_b_persen'], 1) }}</dd></div>
                        @endif
                        <div><dt>MMSI ganda</dt><dd>{{ Angka::bulat($r['mmsi_ganda']) }}</dd></div>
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
                        <p class="rujukan" style="margin-top: 0.25rem">Rujukan {{ implode(', ', $p['sumber']) }}.</p>
                    @endif
                </article>
            @endforeach
        </div>
    </section>

    {{-- ================================================================ uji tahap 1: PERMANOVA dan PERMDISP --}}
    <section class="bagian" aria-labelledby="judul-uji-sebaran">
        <p class="kicker">Uji statistik tahap 1</p>
        <h2 id="judul-uji-sebaran">Verifikasi distribusi data uji</h2>
        <p>
            Tiap pendekatan membagi lintasan per klasternya sendiri, jadi subset ujinya bisa berbeda.
            PERMANOVA menguji apakah pusat sebaran multivariat kedua subset uji bergeser. PERMDISP menguji apakah dispersinya homogen.
            Keduanya dibaca berpasangan pada taraf α 0,05.
        </p>
        <div class="kisi kisi-2 rata-atas">
            @foreach ($koridor as $kunci => $k)
                @include('komponen.uji-sebaran', ['kunci' => $kunci, 'nama' => $k['nama'], 'uji' => $ujiSebaran[$kunci] ?? [], 'lengkap' => true])
            @endforeach
        </div>
        <p class="panel-kaki">
            Pasangan hasil menunjukkan sumber perbedaan. PERMANOVA bermakna tanpa PERMDISP berarti pusatnya bergeser.
            PERMDISP yang ikut bermakna berarti perbedaan sebaran turut berperan.
        </p>
    </section>

    {{-- ================================================================ tab penjelajah --}}
    <section style="margin-top: 2.25rem" aria-label="Penjelajah koridor">
        <div class="tab-daftar" role="tablist" aria-label="Topik eksplorasi" data-tab="koridor">
            @foreach ($tab as $idTab => $judul)
                <button type="button" role="tab" id="tab-{{ $idTab }}" aria-controls="panel-{{ $idTab }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? 0 : -1 }}">
                    <span class="tab-no">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>{{ $judul }}
                </button>
            @endforeach
        </div>

        {{-- ---------------------------------------------------- 1. peta --}}
        <div role="tabpanel" id="panel-peta" aria-labelledby="tab-peta" tabindex="0">
            <div class="bilah">
                <div class="bilah-visual">
                    <div class="peta peta-tinggi" id="peta-koridor" tabindex="0" role="application" aria-label="Peta koridor terpilih dengan cuplikan lintasan"></div>
                    <p class="peta-keterangan">
                        Kotak putus-putus biru menandai batas koridor. Garis tipis adalah cuplikan lintasan klaster MDS-DTW,
                        20 lintasan per klaster, sebagai gambaran kepadatan alur pelayaran. Peta dasar luring memakai garis pantai
                        Natural Earth. Pilih lapisan daring di pojok peta untuk garis pantai yang lebih rinci.
                    </p>
                </div>
                <div class="bilah-kendali">
                    <div class="sakelar" role="group" aria-label="Koridor peta">
                        @foreach ($koridor as $kunci => $k)
                            <button type="button" data-peta-koridor data-nilai="{{ $kunci }}" aria-pressed="{{ $kunci === $kunciAwal ? 'true' : 'false' }}">{{ $k['nama'] }}</button>
                        @endforeach
                    </div>
                    @foreach ($koridor as $kunci => $k)
                        <div data-blok-peta="{{ $kunci }}" @if ($kunci !== $kunciAwal) hidden @endif style="display: grid; gap: 1.25rem">
                            @if (data_get($k, 'bbox'))
                                <dl class="fakta">
                                    <dt>Lintang</dt><dd>{{ Angka::lintang($k['bbox']['lat_min']) }} sampai {{ Angka::lintang($k['bbox']['lat_max']) }}</dd>
                                    <dt>Bujur</dt><dd>{{ Angka::bujur($k['bbox']['lon_min']) }} sampai {{ Angka::bujur($k['bbox']['lon_max']) }}</dd>
                                    <dt>Proyeksi untuk jarak</dt><dd>UTM, EPSG:{{ data_get($k, 'epsg_utm') }}</dd>
                                    <dt>Garis potong</dt><dd>{{ data_get($k, 'garis_potong') ? 'data di timur laut garis dibuang' : 'tidak ada' }}</dd>
                                    <dt>Lintasan untuk pemodelan</dt><dd>{{ Angka::bulat(data_get($k, 'lintasan.untuk_model')) }}</dd>
                                    <dt>Titik setelah interpolasi {{ data_get($meta, 'kerangka.interval_s', 60) }} detik</dt><dd>{{ Angka::bulat(data_get($k, 'lintasan.titik_interpolasi')) }}</dd>
                                </dl>
                            @endif
                            <div>
                                <h3>Praproses</h3>
                                <p class="kecil redup" style="margin: 0.2rem 0 0.75rem">Titik tersisa setelah tiap tahap, relatif terhadap data mentah koridor.</p>
                                <div style="display: grid; gap: 0.6rem">
                                    @foreach ($urutanTahap as $kt)
                                        @php $titik = data_get($tahap[$kunci], "{$kt}.titik"); $awal = data_get($k, 'mentah.titik') ?: 1; @endphp
                                        @continue(! $titik)
                                        <div>
                                            <div class="kecil" style="display: flex; justify-content: space-between; gap: 1rem"><span>{{ data_get($tahap[$kunci], "{$kt}.tahap") }}</span><span class="angka">{{ Angka::bulat($titik) }}</span></div>
                                            <div class="bar-baris" style="grid-template-columns: minmax(0, 1fr); margin-top: 0.25rem"><span class="bar-jalur"><span class="bar-isi" style="--w: {{ $k['warna'] }}; width: {{ round($titik / $awal * 100, 1) }}%"></span></span></div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- ---------------------------------------------------- 2. kualitas data --}}
        <div role="tabpanel" id="panel-kualitas" aria-labelledby="tab-kualitas" tabindex="0" hidden>
            <div class="bilah">
                <div class="bilah-visual">
                    <div class="panel">
                        <h3>Data kosong per variabel</h3>
                        <p>Persentase titik tanpa nilai. Navstatus, ROT, dan SMI kosong pada titik yang sama.</p>
                        <div class="grafik"><canvas id="grafik-hilang" role="img" aria-label="Persentase data kosong per variabel untuk kedua koridor"></canvas></div>
                    </div>
                    <div class="panel">
                        <h3>Pola data kosong</h3>
                        <p>Kombinasi variabel yang kosong bersamaan, seperti matriks pola missing di notebook.</p>
                        <div class="gulir">
                            <table class="tabel tabel-rapat">
                                <thead><tr><th>Pola</th>@foreach ($koridor as $kunci => $k)<th class="angka"><span class="kunci w-{{ $kunci }}">{{ str_replace('Selat ', '', $k['nama']) }}</span></th>@endforeach</tr></thead>
                                <tbody>
                                @foreach (collect(data_get($koridor[$kunciAwal], 'pola_hilang', []))->pluck('pola') as $pola)
                                    <tr>
                                        <th>{{ $pola }}</th>
                                        @foreach ($koridor as $k)
                                            @php $n = data_get(collect(data_get($k, 'pola_hilang', []))->firstWhere('pola', $pola), 'titik'); @endphp
                                            <td class="angka">{{ Angka::persen($n !== null && data_get($k, 'mentah.titik') ? $n / $k['mentah']['titik'] * 100 : null, 2) }} <span class="redup">({{ Angka::bulat($n) }})</span></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="panel">
                        <h3>Nilai COG</h3>
                        <p>COG 0 umumnya nilai bawaan saat kapal diam. COG 360 berarti data tidak tersedia.</p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-cog" role="img" aria-label="Komposisi nilai COG"></canvas></div>
                    </div>
                </div>
                <div class="bilah-kendali">
                    <div class="wawasan" style="--w: var(--hilang)">
                        <p class="kicker" style="color: var(--hilang)">Missing Navstatus / ROT / SMI</p>
                        <div style="display: flex; gap: 2rem; margin: 0.5rem 0 0.75rem">
                            @foreach ($koridor as $kunci => $k)
                                <div><p class="wawasan-angka" style="--w: {{ $k['warna'] }}">{{ Angka::persen($k['ringkas']['tanpa_nav_persen'], 1) }}</p><p class="kecil">{{ $k['nama'] }}</p></div>
                            @endforeach
                        </div>
                        @foreach ($koridor as $kunci => $k)
                            <p>
                                <strong>{{ $k['nama'] }}</strong> memiliki <span class="num">{{ Angka::bulat($k['ringkas']['tanpa_nav_titik']) }}</span> titik tanpa Navstatus, ROT, dan SMI.
                                Jumlah ini terdiri atas <span class="num">{{ Angka::bulat(data_get($k, 'kelas_titik.B')) }}</span> titik Kelas B dan
                                <span class="num">{{ Angka::bulat(data_get($k, 'kelas_titik.Tidak diketahui')) }}</span> titik berkelas tidak diketahui.
                            </p>
                        @endforeach
                        <p>Transponder Kelas B memang tidak mengirim ketiga variabel itu. Jadi sebagian besar data kosong ini bersifat struktural, bukan galat perekaman.</p>
                        <p>Titik berkelas tidak diketahui juga kosong pada seluruh variabel kinematiknya.</p>
                    </div>
                    <dl class="fakta">
                        @foreach ($koridor as $kunci => $k)
                            <dt>{{ str_replace('Selat ', '', $k['nama']) }}: heading/COG/SOG kosong</dt><dd>{{ Angka::persen(data_get($k, 'hilang_persen.COG'), 2) }}</dd>
                        @endforeach
                        @foreach ($koridor as $kunci => $k)
                            <dt>{{ str_replace('Selat ', '', $k['nama']) }}: COG sah setelah dibersihkan</dt><dd>{{ Angka::persen(data_get($k, 'cog_komposisi_bersih_persen.sah'), 1) }}</dd>
                        @endforeach
                    </dl>
                </div>
            </div>
        </div>

        {{-- ---------------------------------------------------- 3. kelas AIS --}}
        <div role="tabpanel" id="panel-kelas" aria-labelledby="tab-kelas" tabindex="0" hidden>
            <div class="bilah">
                <div class="bilah-visual">
                    <div class="panel">
                        <h3>Kapal menurut kelas transponder</h3>
                        <p>MMSI yang tercatat di Kelas A dan B sekaligus dipisahkan.</p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-kelas" role="img" aria-label="Komposisi kapal menurut kelas transponder AIS"></canvas></div>
                    </div>
                    <div class="panel">
                        <h3>Titik AIS menurut kelas transponder</h3>
                        <p>Kelas A melapor jauh lebih sering, sehingga porsi titiknya lebih besar daripada porsi kapalnya.</p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-kelas-titik" role="img" aria-label="Komposisi titik AIS menurut kelas transponder"></canvas></div>
                    </div>
                </div>
                <div class="bilah-kendali">
                    <div class="wawasan">
                        <p class="kicker">Anomali MMSI ganda</p>
                        <div style="display: flex; gap: 2rem; margin: 0.5rem 0 0.75rem">
                            @foreach ($koridor as $kunci => $k)
                                <div><p class="wawasan-angka" style="--w: {{ $k['warna'] }}">{{ Angka::bulat($k['ringkas']['mmsi_ganda']) }}</p><p class="kecil">MMSI ganda, {{ $k['nama'] }}</p></div>
                            @endforeach
                        </div>
                        <p>MMSI yang muncul sebagai Kelas A dan Kelas B sekaligus bisa berarti nomornya dipakai bersama atau salah konfigurasi. Lintasannya perlu dipisahkan saat prapemrosesan.</p>
                    </div>
                    <dl class="fakta">
                        @foreach ($koridor as $kunci => $k)
                            <dt>{{ str_replace('Selat ', '', $k['nama']) }}: kapal Kelas A / Kelas B</dt>
                            <dd>{{ Angka::persen($k['ringkas']['kapal_a_persen'], 1) }} / {{ Angka::persen($k['ringkas']['kapal_b_persen'], 1) }}</dd>
                        @endforeach
                        @foreach ($koridor as $kunci => $k)
                            <dt>{{ str_replace('Selat ', '', $k['nama']) }}: jeda lapor rata-rata A / B</dt>
                            <dd>{{ Angka::desimal(data_get($k, 'jeda.A.rata_menit'), 1) }} / {{ Angka::desimal(data_get($k, 'jeda.B.rata_menit'), 1) }} menit</dd>
                        @endforeach
                        @foreach ($koridor as $kunci => $k)
                            <dt>{{ str_replace('Selat ', '', $k['nama']) }}: MMSI diperiksa dan dibuang</dt>
                            <dd>{{ Angka::bulat(data_get($k, 'mmsi_diperiksa.jumlah')) }}</dd>
                        @endforeach
                    </dl>
                    <div class="kecil redup">
                        @foreach ($koridor as $kunci => $k)
                            @php $alasan = collect(data_get($k, 'mmsi_diperiksa.alasan', []))->map(fn ($n, $a) => str_replace('mmsi', 'MMSI', strtolower($a)).' ('.$n.')')->values(); @endphp
                            <p>Di {{ $k['nama'] }}, MMSI dibuang karena {{ $alasan->count() > 1 ? $alasan->slice(0, -1)->implode(', ').' dan '.$alasan->last() : $alasan->first() }}.</p>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------------------------------------------------- 4. navstatus dan SMI --}}
        <div role="tabpanel" id="panel-navstatus" aria-labelledby="tab-navstatus" tabindex="0" hidden>
            <div class="bilah">
                <div class="bilah-visual">
                    <div class="panel">
                        <h3>Distribusi Navstatus</h3>
                        <p>Proporsi titik AIS Kelas A per kode status navigasi, dikelompokkan seperti di notebook. Arahkan kursor untuk nama lengkap kode.</p>
                        <div class="grafik grafik-tinggi"><canvas id="grafik-navstatus" role="img" aria-label="Proporsi titik per kode Navstatus untuk kedua koridor"></canvas></div>
                    </div>
                    <div class="panel">
                        <h3>Special Manoeuvre Indicator (SMI)</h3>
                        <p>Komposisi kode SMI pada titik yang mengirim nilai SMI.</p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-smi" role="img" aria-label="Komposisi kode SMI kedua koridor"></canvas></div>
                    </div>
                    <div class="panel">
                        <h3>Arah belok dari ROT</h3>
                        <p>Hanya titik yang nilai ROT-nya tersedia.</p>
                        <div class="grafik grafik-pendek"><canvas id="grafik-rot" role="img" aria-label="Komposisi arah belok dari laju putar"></canvas></div>
                    </div>
                </div>
                <div class="bilah-kendali">
                    <div>
                        <h3>Kelompok status navigasi</h3>
                        <p class="kecil redup" style="margin: 0.2rem 0 0.9rem">Persentase titik yang mengirim Navstatus.</p>
                        @foreach ($koridor as $kunci => $k)
                            <p class="kunci w-{{ $kunci }} kecil" style="font-weight: 600; margin-top: 0.6rem">{{ $k['nama'] }}</p>
                            <div class="menang-kalah" style="margin-top: 0.4rem; height: 1rem" role="img"
                                 aria-label="Komposisi kelompok Navstatus {{ $k['nama'] }}: {{ collect($k['navstatus_kelompok'])->map(fn ($v, $g) => $g.' '.Angka::persen($v, 1))->implode(', ') }}">
                                @foreach ($k['navstatus_kelompok'] as $g => $v)
                                    <span style="width: {{ round($v, 2) }}%; background: {{ $warnaKelompok[$g] }}" title="{{ $g }}: {{ Angka::persen($v, 1) }}"></span>
                                @endforeach
                            </div>
                        @endforeach
                        <div class="legenda" style="margin-top: 0.9rem">
                            @foreach ($warnaKelompok as $g => $w)
                                <span class="kunci" style="--w: {{ $w }}">{{ $g }}</span>
                            @endforeach
                        </div>
                    </div>
                    <dl class="fakta">
                        @foreach ($koridor as $kunci => $k)
                            @foreach ($k['navstatus_kelompok'] as $g => $v)
                                <dt>{{ str_replace('Selat ', '', $k['nama']) }}: {{ strtolower($g) }}</dt><dd>{{ Angka::persen($v, 1) }}</dd>
                            @endforeach
                        @endforeach
                    </dl>
                    <div class="wawasan">
                        @foreach ($koridor as $kunci => $k)
                            <p>
                                Di <strong>{{ $k['nama'] }}</strong>, <span class="num">{{ Angka::persen($k['smi_persen'][0] ?? null, 1) }}</span> titik berisi SMI
                                "tidak tersedia". Olah gerak khusus hanya <span class="num">{{ Angka::persen($k['smi_persen'][2] ?? null, 2) }}</span>.
                            </p>
                        @endforeach
                        <p>
                            Dihitung dari {{ Angka::bulat(data_get($koridor, "{$kunciAwal}.navstatus.n")) }} dan
                            {{ Angka::bulat(data_get(collect($koridor)->last(), 'navstatus.n')) }} titik Kelas A dengan kode sel
                            "Status Navigasi" dan "Special Manouvre Indicator" di notebook.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ================================================================ meteo --}}
    <section class="bagian" aria-labelledby="judul-meteo">
        <p class="kicker">Faktor lingkungan</p>
        <h2 id="judul-meteo">Kecepatan kapal terhadap arus, angin, dan gelombang</h2>
        <p>
            Median SOG kapal bergerak dikelompokkan menurut besar faktor dalam enam kelas kuantil. Arah kapal terhadap faktor
            dibagi tiga. Searah berarti selisih arah sampai 45°, berlawanan berarti di atas 135°, dan sisanya menyamping.
        </p>
        <div class="panel">
            <div class="kendali-baris" style="margin-bottom: 1.25rem">
                <div class="sakelar" role="group" aria-label="Koridor">
                    @foreach ($koridor as $kunci => $k)
                        <button type="button" data-meteo-koridor="{{ $kunci }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $k['nama'] }}</button>
                    @endforeach
                </div>
                <div class="sakelar" role="group" aria-label="Faktor">
                    <button type="button" data-meteo-faktor="arus" aria-pressed="true">Arus</button>
                    <button type="button" data-meteo-faktor="angin" aria-pressed="false">Angin</button>
                    <button type="button" data-meteo-faktor="gelombang" aria-pressed="false">Gelombang</button>
                </div>
            </div>
            <div class="grafik"><canvas id="grafik-meteo" role="img" aria-label="Median SOG menurut kelas besar faktor meteo dan arah relatif kapal"></canvas></div>
        </div>
    </section>

    {{-- ================================================================ Data Explorer AIS --}}
    @php
        $ais = $dataAis;
        $awalAis = data_get($ais, 'meta.semua.waktu_min');
        $akhirAis = data_get($ais, 'meta.semua.waktu_max');
        $tglAis = fn ($t) => $t ? \Illuminate\Support\Carbon::createFromTimestampUTC($t)->format('Y-m-d') : null;
        $namaKoridor = collect($koridor)->map(fn ($k) => $k['nama'])->all();
        $desimalAis = fn ($v, $d) => $v === null ? Angka::KOSONG : Angka::desimal($v, $d);
    @endphp
    <section class="bagian bagian-data-ais" aria-labelledby="judul-data-ais" id="data-ais">
        <p class="kicker">Data AIS</p>
        <h2 id="judul-data-ais">Data Explorer AIS</h2>
        <p>
            Eksplorasi data pergerakan kapal pada Selat Sunda dan Selat Madura. Tabel memuat rekaman kedua koridor
            setelah interpolasi 1 menit, yaitu dataset yang dipakai pemodelan di notebook.
        </p>

        @if ($ais)
            <div class="data-ais" data-ais data-url="{{ route('koridor.data-ais') }}">
                <dl class="ais-ringkas" aria-live="polite">
                    <div><dt>Rekaman AIS</dt><dd data-ais-rekaman>{{ Angka::bulat($ais['rekaman']) }}</dd></div>
                    <div><dt>Kapal unik (MMSI)</dt><dd data-ais-kapal>{{ Angka::bulat($ais['kapal']) }}</dd></div>
                    <div><dt>Lintasan</dt><dd data-ais-lintasan>{{ Angka::bulat($ais['lintasan']) }}</dd></div>
                    <div><dt>Koridor dianalisis</dt><dd data-ais-koridor>{{ $ais['koridor'] }}</dd></div>
                </dl>

                <form class="ais-kendali" data-ais-form role="search" aria-label="Saring data AIS">
                    <label class="ais-cari">
                        <span>Cari MMSI atau ID lintasan</span>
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

                <div class="ais-bingkai" data-ais-bingkai tabindex="0" aria-label="Tabel rekaman AIS, bisa digulir">
                    <table class="tabel tabel-ais">
                        <caption class="tersembunyi-visual">Rekaman AIS terinterpolasi 1 menit</caption>
                        <thead>
                        <tr>
                            <th scope="col">Koridor</th><th scope="col">MMSI</th><th scope="col">ID lintasan</th><th scope="col">Waktu (UTC)</th>
                            <th scope="col" class="angka">Lintang (°)</th><th scope="col" class="angka">Bujur (°)</th>
                            <th scope="col" class="angka">SOG (knot)</th><th scope="col" class="angka">COG (°)</th>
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
                    <nav class="ais-halaman" aria-label="Halaman tabel AIS">
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-ais-ke="pertama" disabled>Pertama</button>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-ais-ke="sebelum" disabled>Sebelumnya</button>
                        <span data-ais-posisi>Halaman 1 dari {{ Angka::bulat($ais['halaman_total']) }}</span>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-ais-ke="berikut" @disabled($ais['halaman_total'] <= 1)>Berikutnya</button>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-ais-ke="terakhir" @disabled($ais['halaman_total'] <= 1)>Terakhir</button>
                    </nav>
                    <button type="button" class="tombol-teks" data-ais-perluas aria-expanded="false">Lihat seluruh data</button>
                </div>
                <p class="panel-kaki">
                    Data tersebut merupakan data yang digunakan dalam pemodelan.
                </p>
            </div>
        @else
            <div class="kosong">
                <h3>Basis data AIS belum disiapkan</h3>
                <p>Jalankan <code>notebook/ekspor_data_ais.py</code> untuk menyalin data pemodelan AIS ke basis data dashboard.</p>
            </div>
        @endif

        {{-- statistik lengkap kedua koridor (dulu akordeon terpisah), kini bagian dari Data Explorer --}}
        <details class="rincian ais-statistik">
            <summary id="judul-profil">Statistik lengkap data AIS kedua koridor</summary>
            <div class="rincian-isi">
                <div class="gulir">
                    <table class="tabel">
                        <thead>
                        <tr>
                            <th>Ukuran</th>
                            @foreach ($koridor as $kunci => $k)
                                <th class="angka"><span class="kunci w-{{ $kunci }}">{{ $k['nama'] }}</span></th>
                            @endforeach
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($baris as [$label, $nilai])
                            <tr>
                                <th>{{ $label }}</th>
                                @foreach ($koridor as $k)
                                    <td class="angka">{{ $nilai($k) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        <tr>
                            <th>Titik asli pada lintasan pemodelan</th>
                            @foreach ($koridor as $k) <td class="angka">@angka(data_get($k, 'lintasan.titik_asli'))</td> @endforeach
                        </tr>
                        <tr>
                            <th>SOG tidak sah yang diperbaiki atau dibuang</th>
                            @foreach ($koridor as $k) <td class="angka">@angka(data_get($k, 'sog_diperbaiki.tidak_sah'))</td> @endforeach
                        </tr>
                        </tbody>
                    </table>
                </div>
                <p class="panel-kaki">
                    Interpolasi posisi memakai Hermite kubik dengan pembatas Fritsch-Carlson. SOG dan COG memakai PCHIP.
                    Data meteo berasal dari {{ data_get($meta, 'sumber_meteo') }}.
                </p>
            </div>
        </details>
    </section>
@endsection

@include('komponen.pustaka-peta')
@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/koridor.js')" defer></script>
    <script src="@aset('js/halaman/data-ais.js')" defer></script>
@endpush
