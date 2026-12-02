@extends('tata-letak.utama')

@section('judul', $prediksi->judul)

@php
    use App\Support\Angka;

    $metode = config('msife.metode');
    $dipakai = collect($prediksi->model)->pluck('kunci')->all();
    $namaPelaku = collect($metode)->map(fn ($m) => $m['nama'])->all() + ['cv' => 'Kecepatan tetap', 'diam' => 'Diam di tempat'];
    $pelaku = array_merge($dipakai, ['cv', 'diam']);
    $metrik = data_get($prediksi->ringkas, 'metrik', []);
    $bp = data_get($prediksi->ringkas, 'berpasangan');
    $opsi = $prediksi->opsi ?? [];
    $kerangka = data_get($prediksi->ringkas, 'kerangka', []);
    $interval = (float) ($kerangka['interval_s'] ?? 60);
    $menit = fn ($detik) => Angka::desimal($detik / 60, fmod($detik / 60, 1.0) == 0.0 ? 0 : 1);
    $horizon = $menit((float) ($kerangka['horizon_s'] ?? ($kerangka['n_langkah'] ?? 10) * $interval));
    $konteks = $menit(($kerangka['panjang_sekuens'] ?? 6) * $interval);
    $ci95 = data_get($prediksi->ringkas, 'ci95_ADE_bergerak') ?? [];
    $ci95Cv = data_get($prediksi->ringkas, 'ci95_selisih_cv') ?? [];
    $haluan = data_get($prediksi->ringkas, 'haluan');
    $pengaruh = data_get($prediksi->ringkas, 'pengaruh');
    $rentang = fn ($ci) => is_array($ci) && count($ci) === 2 ? Angka::desimal($ci[0], 4).' s.d. '.Angka::desimal($ci[1], 4) : Angka::KOSONG;
    $adaEvaluasi = $prediksi->jumlah_jendela > 0;
    $gayaKunci = ['mds_dtw' => 'kunci-putus', 'fda_bfpca' => 'kunci-titik', 'cv' => 'kunci-putus', 'diam' => 'kunci-titik'];
@endphp

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/prediksi.css')">
@endpush

@section('isi')
    <header class="kepala-baris kepala-panel">
        <div class="kepala-halaman">
            <p class="kicker">Hasil prediksi</p>
            <h1>{{ $prediksi->judul }}</h1>
            <p>
                <span class="kunci w-{{ $prediksi->koridor }}">{{ $prediksi->namaKoridor() }}</span>,
                data {{ $prediksi->nama_masukan }}, dijalankan {{ $prediksi->created_at->translatedFormat('j F Y H.i') }}
                dalam {{ Angka::desimal($prediksi->durasi_detik, 2) }} detik.
                @if ($prediksi->contoh) <span class="tanda tanda-contoh">contoh sintetis</span> @endif
            </p>
        </div>
        <div class="aksi">
            @if ($adaHasil) <a href="{{ route('prediksi.data', $prediksi) }}" download="prediksi-{{ $prediksi->kode }}.json">Unduh hasil (JSON)</a> @endif
            @auth
                <form method="post" action="{{ route('prediksi.destroy', $prediksi) }}" data-konfirmasi="Hapus prediksi ini?">
                    @csrf @method('delete')
                    <button type="submit" class="tombol-teks tombol-bahaya">Hapus</button>
                </form>
            @endauth
        </div>
    </header>

    @if ($prediksi->contoh)
        <div class="pesan pesan-awas">Prediksi ini memakai model atau data sintetis untuk uji alur. Angkanya bukan hasil penelitian.</div>
    @endif
    @unless ($adaHasil)
        <div class="pesan pesan-galat">Berkas hasil prediksi tidak ada lagi di storage. Jalankan ulang prediksinya.</div>
    @endunless
    <div id="peringatan" hidden></div>

    <section class="bagian" aria-labelledby="judul-ringkas">
        <h2 id="judul-ringkas">Galat prediksi</h2>
        <p>
            @angka($prediksi->jumlah_lintasan) lintasan, @angka($prediksi->jumlah_jendela) jendela
            (@angka(data_get($prediksi->ringkas, 'n_bergerak')) saat kapal bergerak). Tiap jendela memakai
            {{ $konteks }} menit terakhir sebagai konteks untuk memprediksi {{ $horizon }} menit ke depan sekaligus.
            Model Multi-Source Information Fusion Enhanced Network (MSIFE) yang dipakai adalah
            @foreach ($prediksi->model as $m)
                {{ $namaPelaku[$m['kunci']] ?? $m['kunci'] }} "{{ $m['nama'] }}"{{ $loop->last ? '.' : ',' }}
            @endforeach
        </p>

        @if ($adaEvaluasi)
            <div class="kisi kisi-lebar-sempit rata-atas">
                <div class="panel">
                    <div class="gulir">
                        <table class="tabel tabel-bungkus">
                            <thead>
                            <tr>
                                <th rowspan="2">Prediksi dari</th>
                                <th colspan="3" class="angka">Semua jendela (km)</th>
                                <th colspan="4" class="angka">Kapal bergerak (km)</th>
                            </tr>
                            <tr>
                                <th class="angka">Average Displacement Error</th><th class="angka">Final Displacement Error</th><th class="angka">Maximum Displacement Error</th>
                                <th class="angka">Average Displacement Error</th><th class="angka">Final Displacement Error</th><th class="angka">Maximum Displacement Error</th>
                                <th class="angka">Selang kepercayaan 95% Average Displacement Error</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($pelaku as $p)
                                <tr>
                                    <th><span class="kunci kunci-bungkus {{ $gayaKunci[$p] ?? '' }} w-{{ $p }}">{{ $namaPelaku[$p] ?? $p }}</span></th>
                                    <td class="angka">@desimal(data_get($metrik, "semua.{$p}.ADE_km"), 4)</td>
                                    <td class="angka">@desimal(data_get($metrik, "semua.{$p}.FDE_km"), 4)</td>
                                    <td class="angka">@desimal(data_get($metrik, "semua.{$p}.MDE_km"), 4)</td>
                                    <td class="angka">@desimal(data_get($metrik, "bergerak.{$p}.ADE_km"), 4)</td>
                                    <td class="angka">@desimal(data_get($metrik, "bergerak.{$p}.FDE_km"), 4)</td>
                                    <td class="angka">@desimal(data_get($metrik, "bergerak.{$p}.MDE_km"), 4)</td>
                                    <td class="angka" style="white-space: nowrap">{{ $rentang($ci95[$p] ?? null) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="panel-kaki">
                        Kecepatan tetap dan diam di tempat adalah acuan sederhana tanpa model. Selang kepercayaan 95% berasal dari
                        bootstrap per lintasan sebanyak {{ Angka::bulat(data_get($opsi, 'n_bootstrap', 2000)) }} ulangan, sama seperti di notebook.
                        @foreach ($dipakai as $p)
                            @if (! empty($ci95Cv[$p]))
                                Selang kepercayaan selisih Average Displacement Error {{ $namaPelaku[$p] ?? $p }} dan kecepatan tetap saat bergerak adalah {{ $rentang($ci95Cv[$p]) }} km{{ $ci95Cv[$p][0] > 0 ? ', model lebih buruk' : ($ci95Cv[$p][1] < 0 ? ', model lebih baik' : ', tidak berbeda nyata') }}.
                            @endif
                        @endforeach
                        @if ($bp && data_get($bp, 'strata.semua.n_lintasan'))
                            @php $s = $bp['strata']['semua']; @endphp
                            {{ $namaPelaku[$bp['b']] ?? $bp['b'] }} lebih akurat daripada {{ $namaPelaku[$bp['a']] ?? $bp['a'] }} pada
                            @persen($s['b_lebih_baik_persen_lintasan'], 0) dari @angka($s['n_lintasan']) lintasan
                            dan @persen($s['b_lebih_baik_persen_jendela'], 0) jendela.{{ is_numeric($s['dm_p'] ?? null) && $s['n_lintasan'] >= 6 ? ' Uji Diebold-Mariano memberi statistik '.Angka::desimal($s['dm_statistik'], 4).' dan nilai p '.Angka::nilaiP($s['dm_p']).($s['dm_p'] < 0.05 ? ', jadi selisihnya signifikan.' : ', jadi selisihnya tidak signifikan.') : '' }}
                            @if (! empty(data_get($bp, 'strata.bergerak.ci95_selisih_ADE_km')))
                                Selang kepercayaan 95% selisih Average Displacement Error kapal bergerak, {{ $namaPelaku[$bp['b']] ?? $bp['b'] }} dikurangi {{ $namaPelaku[$bp['a']] ?? $bp['a'] }},
                                adalah {{ $rentang(data_get($bp, 'strata.bergerak.ci95_selisih_ADE_km')) }} km.
                            @endif
                        @endif
                    </p>
                </div>
                <div class="panel">
                    <div class="panel-kepala">
                        <h3>Galat menurut horizon</h3>
                        <div class="sakelar sakelar-kecil" role="group" aria-label="Strata jendela">
                            <button type="button" data-kurva-strata="semua" aria-pressed="true">Semua</button>
                            <button type="button" data-kurva-strata="bergerak" aria-pressed="false">Bergerak</button>
                        </div>
                    </div>
                    <div class="grafik"><canvas id="grafik-kurva" role="img" aria-label="Galat rata-rata tiap langkah prediksi untuk tiap model dan acuan"></canvas></div>
                    <div class="legenda prediksi-legenda" aria-hidden="true">
                        @foreach ($pelaku as $p)
                            <span class="kunci kunci-bungkus {{ $gayaKunci[$p] ?? '' }} w-{{ $p }}">{{ $namaPelaku[$p] ?? $p }}</span>
                        @endforeach
                    </div>
                </div>
            </div>
        @else
            <div class="pesan pesan-awas">
                Lintasan di data ini terlalu pendek untuk dievaluasi, jadi tidak ada galat yang bisa dihitung.
                Prakiraan ke depan tetap tersedia di peta.
            </div>
        @endif
    </section>

    @if ($adaEvaluasi && $haluan)
        <section class="bagian" aria-labelledby="judul-haluan">
            <h2 id="judul-haluan">Galat menurut kondisi haluan</h2>
            <p>
                Jendela dikelompokkan menurut perubahan haluan aktual sepanjang horizon. Jendela disebut lurus bila total perubahan arah
                di bawah {{ Angka::bulat($haluan['lurus_deg'] ?? 5) }}°, dan manuver bila minimal {{ Angka::bulat($haluan['manuver_deg'] ?? 30) }}°.
                Jendela dengan segmen terlalu pendek atau di antara keduanya tidak ikut.
            </p>
            <div class="panel">
                <div class="gulir">
                    <table class="tabel tabel-bungkus">
                        <thead>
                        <tr>
                            <th>Kondisi</th><th class="angka">Jendela</th><th>Prediksi dari</th>
                            <th class="angka">Average Displacement Error (km)</th><th class="angka">Final Displacement Error (km)</th><th class="angka">Maximum Displacement Error (km)</th>
                            <th class="angka">Lebih baik dari kecepatan tetap</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach (['lurus' => 'Lurus', 'manuver' => 'Manuver'] as $k => $label)
                            @foreach (array_merge($dipakai, ['cv']) as $p)
                                <tr>
                                    @if ($loop->first)
                                        <th rowspan="{{ count($dipakai) + 1 }}">{{ $label }}</th>
                                        <td class="angka" rowspan="{{ count($dipakai) + 1 }}">@angka(data_get($haluan, "jumlah.{$k}"))</td>
                                    @endif
                                    <td><span class="kunci kunci-bungkus {{ $gayaKunci[$p] ?? '' }} w-{{ $p }}">{{ $namaPelaku[$p] ?? $p }}</span></td>
                                    <td class="angka">@desimal(data_get($haluan, "metrik.{$k}.{$p}.ADE_km"), 4)</td>
                                    <td class="angka">@desimal(data_get($haluan, "metrik.{$k}.{$p}.FDE_km"), 4)</td>
                                    <td class="angka">@desimal(data_get($haluan, "metrik.{$k}.{$p}.MDE_km"), 4)</td>
                                    <td class="angka">{{ $p === 'cv' ? '' : Angka::persen(data_get($haluan, "unggul_dari_cv_persen.{$k}.{$p}"), 1) }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="panel-kaki">
                    @angka(data_get($haluan, 'jumlah.antara')) jendela lain berada di antara keduanya.
                    Kolom terakhir berisi persentase jendela dengan Average Displacement Error model lebih kecil daripada kecepatan tetap.
                </p>
            </div>
        </section>
    @endif

    @if ($adaEvaluasi && $pengaruh && ! empty($pengaruh['model']))
        <section class="bagian" aria-labelledby="judul-pengaruh">
            <h2 id="judul-pengaruh">Pengaruh grup fitur</h2>
            <p>
                Pengaruh tiap grup fitur diukur dengan importance permutasi seperti di notebook. Satu grup fitur diacak antarjendela
                di dalam tiap klaster, lalu kenaikan Average Displacement Error dicatat. Makin besar kenaikannya, makin bergantung model
                pada grup itu. Nilai adalah rata-rata dari {{ Angka::bulat($pengaruh['n_ulang'] ?? 3) }} pengacakan, lengkap dengan simpangan bakunya (±).
            </p>
            <div class="kisi kisi-2 rata-atas">
                @foreach ($pengaruh['model'] as $kunci => $isi)
                    <div class="panel">
                        <h3><span class="kunci kunci-bungkus {{ $gayaKunci[$kunci] ?? '' }} w-{{ $kunci }}">{{ $namaPelaku[$kunci] ?? $kunci }}</span></h3>
                        <div class="gulir">
                            <table class="tabel tabel-rapat tabel-bungkus">
                                <thead>
                                <tr><th>Grup diacak</th><th class="angka">Kenaikan Average Displacement Error, semua jendela (km)</th><th class="angka">Kenaikan Average Displacement Error, kapal bergerak (km)</th><th class="angka">Kenaikan saat bergerak</th></tr>
                                </thead>
                                <tbody>
                                @foreach ($isi['grup'] ?? [] as $g)
                                    <tr>
                                        <th>{{ $g['grup'] }}</th>
                                        <td class="angka" style="white-space: nowrap">@desimal($g['naik_ADE_semua_km'], 4){{ isset($g['naik_ADE_semua_km_sd']) ? ' ± '.Angka::desimal($g['naik_ADE_semua_km_sd'], 4) : '' }}</td>
                                        <td class="angka" style="white-space: nowrap">@desimal($g['naik_ADE_bergerak_km'], 4){{ isset($g['naik_ADE_bergerak_km_sd']) ? ' ± '.Angka::desimal($g['naik_ADE_bergerak_km_sd'], 4) : '' }}</td>
                                        <td class="angka">@persen($g['naik_ADE_bergerak_persen'], 1)</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="panel-kaki">
                            Average Displacement Error dasar sebelum pengacakan adalah @desimal(data_get($isi, 'dasar.ADE_semua_km'), 4) km untuk semua jendela
                            dan @desimal(data_get($isi, 'dasar.ADE_bergerak_km'), 4) km untuk kapal bergerak.
                        </p>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="bagian" aria-labelledby="judul-peta">
        <h2 id="judul-peta">Peta prediksi</h2>
        <p>
            Garis abu-abu adalah riwayat yang dilihat model, garis navy adalah posisi aktual sesudahnya, dan garis putus atau titik
            berwarna adalah prediksi tiap pendekatan.
        </p>

        <div class="panel" id="hasil-prediksi">
            <div class="kendali">
                <div class="kendali-baris">
                    <div class="kolom" style="min-width: 16rem">
                        <label for="pilih-lintasan">Lintasan kapal</label>
                        <select id="pilih-lintasan"></select>
                    </div>
                    <div class="kolom">
                        <span class="label">Tampilan</span>
                        <div class="sakelar" role="group" aria-label="Tampilan peta">
                            <button type="button" data-mode="satu" aria-pressed="true">Satu jendela</button>
                            <button type="button" data-mode="semua" aria-pressed="false">Semua jendela</button>
                            <button type="button" data-mode="prakiraan" aria-pressed="false">Prakiraan ke depan</button>
                        </div>
                    </div>
                    <label class="centang" style="align-self: end; padding-bottom: 0.55rem">
                        <input type="checkbox" id="tampil-cv"> <span>Tampilkan acuan kecepatan tetap</span>
                    </label>
                </div>
                <div class="geser" id="geser-jendela">
                    <button type="button" class="tombol tombol-garis tombol-kecil" id="jendela-mundur" aria-label="Jendela sebelumnya">Sebelumnya</button>
                    <input type="range" id="jendela" min="0" max="0" value="0" step="1" aria-label="Pilih jendela">
                    <button type="button" class="tombol tombol-garis tombol-kecil" id="jendela-maju" aria-label="Jendela berikutnya">Berikutnya</button>
                </div>
                <p class="keterangan-jendela" id="keterangan-jendela" aria-live="polite">Memuat hasil prediksi...</p>
            </div>

            <div class="peta peta-tinggi" id="peta-prediksi" tabindex="0" role="application" aria-label="Peta lintasan asli dan prediksi" style="margin-top: 1rem"></div>

            <div class="legenda">
                <span class="kunci kunci-garis w-konteks">Riwayat {{ $konteks }} menit terakhir</span>
                <span class="kunci kunci-garis w-asli">Posisi aktual</span>
                @foreach ($dipakai as $p)
                    <span class="kunci kunci-bungkus {{ $p === 'mds_dtw' ? 'kunci-putus' : 'kunci-titik' }} w-{{ $p }}">Prediksi {{ $namaPelaku[$p] ?? $p }}</span>
                @endforeach
                <span class="kunci kunci-putus w-cv">Kecepatan tetap</span>
            </div>

            <div class="gulir" style="margin-top: 1rem" id="wadah-galat-jendela" hidden>
                <table class="tabel tabel-rapat">
                    <thead><tr><th>Jendela ini</th><th class="angka">Galat rata-rata (m)</th><th class="angka">Galat di akhir horizon (m)</th></tr></thead>
                    <tbody id="galat-jendela"></tbody>
                </table>
            </div>
        </div>

        @if ($adaEvaluasi)
            <div class="panel">
                <h3>Galat sepanjang lintasan terpilih</h3>
                <p>Average Displacement Error tiap jendela menurut waktu. Klik satu titik untuk menampilkan jendela itu di peta.</p>
                <div class="grafik"><canvas id="grafik-jendela" role="img" aria-label="Average Displacement Error tiap jendela sepanjang lintasan terpilih"></canvas></div>
                <div class="legenda prediksi-legenda" aria-hidden="true">
                    @foreach (array_merge($dipakai, ['cv']) as $p)
                        <span class="kunci kunci-bungkus {{ $gayaKunci[$p] ?? '' }} w-{{ $p }}">{{ $namaPelaku[$p] ?? $p }}</span>
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    <section class="bagian" aria-labelledby="judul-lintasan">
        <h2 id="judul-lintasan">Per lintasan</h2>
        <p>Klik satu baris untuk menampilkannya di peta. Kolom klaster menunjukkan model klaster yang melayani lintasan itu.</p>
        <div class="panel">
            <div class="gulir">
                <table class="tabel tabel-rapat tabel-bungkus" id="tabel-lintasan">
                    <thead>
                    <tr>
                        <th>Lintasan</th><th class="angka">Titik</th><th class="angka">Jendela</th><th class="angka">Bergerak</th>
                        @foreach ($dipakai as $p) <th>Klaster {{ $namaPelaku[$p] ?? $p }}</th> @endforeach
                        @foreach ($dipakai as $p) <th class="angka">Average Displacement Error {{ $namaPelaku[$p] ?? $p }}</th> @endforeach
                        <th class="angka">Average Displacement Error kecepatan tetap</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <p class="panel-kaki">
                Average Displacement Error dalam km. Pengaturan yang dipakai adalah horizon {{ $horizon }} menit ({{ $kerangka['n_langkah'] ?? '?' }} langkah, prediksi langsung),
                jendela bergeser {{ $opsi['langkah'] ?? ($kerangka['langkah_jendela'] ?? '?') }} titik,
                ambang bergerak {{ Angka::bulat($opsi['ambang_gerak_m_per_menit'] ?? ($kerangka['ambang_gerak_m_per_menit'] ?? 50)) }} m per menit
                ({{ Angka::bulat($kerangka['ambang_gerak_m'] ?? null) }} m per horizon), interpolasi {{ $opsi['interpolasi'] ?? 'otomatis' }}.
            </p>
        </div>
    </section>
@endsection

@include('komponen.pustaka-peta')
@include('komponen.data', ['data' => $dataHalaman + ['pelaku' => $dipakai, 'nama' => $namaPelaku]])

@push('skrip')
    <script src="@aset('js/halaman/formulir.js')" defer></script>
    <script src="@aset('js/halaman/prediksi-tampil.js')" defer></script>
@endpush
