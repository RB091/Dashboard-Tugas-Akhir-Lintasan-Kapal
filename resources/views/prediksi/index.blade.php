@extends('tata-letak.utama')

@section('judul', 'Prediksi')
@section('kelas_isi', 'isi-penuh')

@php
    use App\Support\Angka;
    $metode = config('msife.metode');
    $labelH = fn ($m) => Angka::bulat($m).' menit';
    $hAwal = count($horizon) ? count($horizon) - 1 : 0;
    // gaya garis tiap pelaku: warna dan pola garis sama dengan peta dan grafik (aktual penuh, metode putus/titik, acuan putus)
    $pelakuPeta = [
        'asli' => ['kunci-garis', 'Lintasan aktual', true],
        'mds_dtw' => ['kunci-putus', $metode['mds_dtw']['nama'], true],
        'fda_bfpca' => ['kunci-titik', $metode['fda_bfpca']['nama'], true],
        'cv' => ['kunci-putus', 'Kecepatan tetap (acuan tanpa model)', false],
    ];
@endphp

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/prediksi.css')">
@endpush

@section('isi')
    <div class="wadah">
        <header class="kepala-panel kepala-baris prediksi-kepala">
            <div class="kepala-halaman">
                <p class="kicker">Prediksi posisi kapal</p>
                <h1 id="judul-kanvas">Prediksi lintasan kapal</h1>
                <p>
                    Bandingkan posisi aktual kapal dengan prediksi kedua pendekatan pada lintasan uji dan titik awal yang sama.
                    Tiap horizon diprediksi oleh model Multi-Source Information Fusion Enhanced Network (MSIFE) tersendiri
                    dari enam menit data terakhir yang sama.
                </p>
            </div>
        </header>
    </div>

    {{-- ================================================================ ruang kerja prediksi --}}
    @if ($adaContoh)
        <section class="wadah prediksi-ruang" aria-labelledby="judul-kanvas" data-kanvas>
            <div class="prediksi-alat" role="group" aria-label="Pengaturan prediksi">
                <div class="alat-grup">
                    <span class="label-kecil" id="label-wilayah">Wilayah perairan</span>
                    <div class="sakelar sakelar-kecil" role="group" aria-labelledby="label-wilayah">
                        @foreach (config('msife.koridor') as $k => $atur)
                            <button type="button" data-kanvas-koridor data-nilai="{{ $k }}" aria-pressed="{{ $k === $dataHalaman['koridor_awal'] ? 'true' : 'false' }}"
                                    @disabled(! $dataHalaman['koridor'][$k]['ada'])>{{ $atur['nama'] }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="alat-grup alat-lintasan">
                    <label class="label-kecil" for="kanvas-lintasan">Lintasan kapal</label>
                    <select id="kanvas-lintasan"><option>Memuat...</option></select>
                </div>
                <div class="alat-grup alat-jendela">
                    <span class="label-kecil" id="label-jendela">Titik awal prediksi</span>
                    <div class="navigasi-jendela" role="group" aria-labelledby="label-jendela">
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-jendela="-1" aria-label="Titik awal sebelumnya">
                            <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M10 3 L5 8 L10 13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <p id="kanvas-jendela" aria-live="polite">-</p>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-jendela="1" aria-label="Titik awal berikutnya">
                            <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M6 3 L11 8 L6 13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                    </div>
                </div>
                <div class="alat-grup">
                    <span class="label-kecil" id="label-horizon">Horizon prediksi</span>
                    <div class="alat-horizon">
                        <div class="sakelar sakelar-kecil" role="group" aria-labelledby="label-horizon">
                            @foreach ($horizon as $h)
                                <button type="button" data-kanvas-h data-nilai="{{ $loop->index }}" aria-pressed="{{ $loop->index === $hAwal ? 'true' : 'false' }}">{{ $labelH($h) }}</button>
                            @endforeach
                        </div>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-putar aria-label="Putar semua horizon berurutan">
                            <svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true"><path d="M4 2.5 L13 8 L4 13.5 Z" fill="currentColor"/></svg>
                            <span>Putar</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="prediksi-kisi">
                <div class="prediksi-peta-blok">
                    <div class="peta prediksi-peta" id="peta-kanvas" tabindex="0" role="application" aria-label="Peta lintasan aktual dan prediksi kedua pendekatan"></div>
                    <fieldset class="prediksi-lapis">
                        <legend>Tampilkan pada peta dan grafik</legend>
                        <div class="prediksi-lapis-daftar">
                            @foreach ($pelakuPeta as $p => [$gaya, $nama, $aktif])
                                <label>
                                    <input type="checkbox" data-lapis="{{ $p }}" @checked($aktif)>
                                    <span class="kunci {{ $gaya }} w-{{ $p }}">{{ $nama }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="prediksi-lapis-tetap">
                            <span class="kunci kunci-garis w-konteks">Riwayat enam menit sebelum titik awal</span>
                            <span class="kunci kunci-titik-awal">Titik awal prediksi</span>
                        </p>
                    </fieldset>
                    <p class="panel-kaki">
                        Sampel diambil dari lintasan uji yang dipakai bersama oleh kedua pendekatan, sehingga keduanya dinilai pada kondisi yang sama.
                        <x-info label="Tentang data peta">Garis tipis berwarna adalah seluruh jalur lintasan terpilih. Posisi aktual dan prediksi ditandai tiap menit. Arahkan kursor ke titik untuk melihat menit dan galatnya.</x-info>
                    </p>
                </div>

                <aside class="prediksi-samping" id="laci-telemetri" aria-label="Galat dan karakteristik prediksi">
                    <div class="panel">
                        <div class="panel-kepala">
                            <div>
                                <h2 class="prediksi-judul-panel">Galat pada horizon <span id="tel-horizon">-</span></h2>
                                <p id="tel-ket">-</p>
                            </div>
                        </div>
                        <p class="telemetri-judul">
                            Average Displacement Error, dalam meter
                            <x-info label="Tentang galat">Average Displacement Error adalah rata-rata jarak posisi prediksi ke posisi aktual sampai menit terpilih. Final Displacement Error adalah jarak pada menit terakhir. Galat dihitung dengan jarak haversine.</x-info>
                        </p>
                        <div class="telemetri" aria-live="polite">
                            @foreach (['mds_dtw' => ['kunci-putus', $metode['mds_dtw']['nama']], 'fda_bfpca' => ['kunci-titik', $metode['fda_bfpca']['nama']], 'cv' => ['kunci-putus', 'Kecepatan tetap']] as $p => [$gaya, $nama])
                                <div class="telemetri-baris" data-tel-baris="{{ $p }}">
                                    <div>
                                        <span class="kunci {{ $gaya }} w-{{ $p }}">{{ $nama }}</span>
                                        <p class="telemetri-ket">Final Displacement Error <span data-tel-fde="{{ $p }}">-</span>, rata-rata seluruh titik awal <span data-tel-rerata="{{ $p }}">-</span></p>
                                    </div>
                                    <p class="telemetri-angka"><span data-tel-ade="{{ $p }}">-</span><small>m</small></p>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="panel">
                        <h3>Perubahan galat tiap menit</h3>
                        <p>Jarak posisi prediksi ke posisi aktual pada tiap menit horizon untuk titik awal terpilih.</p>
                        <div class="grafik prediksi-grafik"><canvas id="grafik-galat-menit" role="img" aria-label="Galat tiap menit untuk kedua pendekatan dan kecepatan tetap"></canvas></div>
                        <div class="legenda prediksi-legenda" aria-hidden="true">
                            <span class="kunci kunci-putus w-mds_dtw">{{ $metode['mds_dtw']['nama'] }}</span>
                            <span class="kunci kunci-titik w-fda_bfpca">{{ $metode['fda_bfpca']['nama'] }}</span>
                            <span class="kunci kunci-putus w-cv">Kecepatan tetap</span>
                        </div>
                    </div>

                    <div class="panel">
                        <h3>Karakteristik prediksi</h3>
                        <dl class="fakta prediksi-fakta">
                            <dt>Waktu titik awal</dt><dd id="tel-waktu">-</dd>
                            <dt>Kondisi kapal</dt><dd id="tel-kondisi">-</dd>
                            <dt>Perpindahan aktual dalam {{ $labelH(end($horizon) ?: 10) }}</dt><dd id="tel-pindah">-</dd>
                            <dt>Klaster pada {{ $metode['mds_dtw']['nama'] }}</dt><dd id="tel-klaster-mds">-</dd>
                            <dt>Klaster pada {{ $metode['fda_bfpca']['nama'] }}</dt><dd id="tel-klaster-fda">-</dd>
                            <dt>Titik awal pada lintasan ini</dt><dd id="tel-n">-</dd>
                            <dt>Titik setelah interpolasi</dt><dd id="tel-titik">-</dd>
                        </dl>
                    </div>
                </aside>
            </div>
        </section>
    @else
        <div class="wadah">
            <div class="kosong" style="margin-top: 2rem">
                <h3>Contoh prediksi belum tersedia</h3>
                <p>Jalankan sel ekspor terbaru di notebook, lalu impor hasilnya di halaman Data notebook.</p>
            </div>
        </div>
    @endif

    {{-- ================================================================ riwayat prediksi --}}
    <div class="wadah">
        <section class="bagian" aria-labelledby="judul-daftar" style="margin-bottom: 4rem">
            <div class="kepala-baris" style="margin-bottom: 1.5rem">
                <div>
                    <p class="kicker">Data unggahan</p>
                    <h2 id="judul-daftar">Riwayat prediksi</h2>
                    <p style="margin-top: 0.4rem">Hasil prediksi model terlatih pada data Automatic Identification System yang diunggah pengelola.</p>
                </div>
                <div class="aksi">
                    <nav class="sakelar" aria-label="Saring koridor">
                        <a href="{{ route('prediksi.index') }}" aria-current="{{ $koridorDipilih ? 'false' : 'true' }}">Semua</a>
                        @foreach (config('msife.koridor') as $k => $atur)
                            <a href="{{ route('prediksi.index', ['koridor' => $k]) }}" aria-current="{{ $koridorDipilih === $k ? 'true' : 'false' }}">{{ $atur['nama'] }}</a>
                        @endforeach
                    </nav>
                    @auth
                        <a class="tombol" href="{{ route('prediksi.create') }}">Prediksi baru</a>
                    @endauth
                </div>
            </div>

            @if ($daftar->isEmpty())
                <div class="kosong">
                    <h3>Belum ada prediksi</h3>
                    @auth
                        @if ($adaModel)
                            <p>Pilih model, unggah data Automatic Identification System, lalu lihat hasilnya di peta.</p>
                            <a class="tombol" href="{{ route('prediksi.create') }}">Prediksi baru</a>
                        @else
                            <p>Unggah dulu model terlatih dari notebook, atau pasang contoh sintetis dengan <code>php artisan dashboard:contoh</code>.</p>
                            <a class="tombol" href="{{ route('model.index') }}">Buka halaman model</a>
                        @endif
                    @else
                        <p>Prediksi dijalankan oleh pengelola. <a href="{{ route('login') }}">Masuk</a> untuk membuat prediksi.</p>
                    @endauth
                </div>
            @else
                <div class="gulir">
                    <table class="tabel tabel-bungkus">
                        <thead>
                        <tr>
                            <th>Data</th><th>Koridor</th><th class="angka">Lintasan</th><th class="angka">Jendela</th>
                            @foreach ($metode as $m) <th class="angka">{{ $m['nama'] }}</th> @endforeach
                            <th class="angka">Kecepatan tetap</th><th>Dijalankan</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($daftar as $p)
                            <tr>
                                <th>
                                    <a href="{{ route('prediksi.show', $p) }}">{{ $p->judul }}</a>
                                    <div class="kecil">{{ $p->nama_masukan }}</div>
                                    @if ($p->contoh) <span class="tanda tanda-contoh">contoh sintetis</span> @endif
                                </th>
                                <td><span class="kunci w-{{ $p->koridor }}">{{ $p->namaKoridor() }}</span></td>
                                <td class="angka">@angka($p->jumlah_lintasan)</td>
                                <td class="angka">@angka($p->jumlah_jendela)</td>
                                @foreach ($metode as $km => $m)
                                    <td class="angka">{{ $p->ade($km) === null ? Angka::KOSONG : Angka::desimal($p->ade($km), 4) }}</td>
                                @endforeach
                                <td class="angka">{{ $p->ade('cv') === null ? Angka::KOSONG : Angka::desimal($p->ade('cv'), 4) }}</td>
                                <td class="nowrap">{{ $p->created_at->translatedFormat('j M Y H.i') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="panel-kaki">
                    Kolom pendekatan dan kecepatan tetap berisi Average Displacement Error dalam km, dirata-ratakan dari semua jendela
                    yang memiliki posisi aktual.
                </p>
                {{ $daftar->links() }}
            @endif
        </section>
    </div>
@endsection

@include('komponen.pustaka-peta')
@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/prediksi-kanvas.js')" defer></script>
@endpush
