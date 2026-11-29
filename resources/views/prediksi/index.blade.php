@extends('tata-letak.utama')

@section('judul', 'Prediksi')
@section('kelas_isi', 'isi-penuh')

@php
    use App\Support\Angka;
    $metode = config('msife.metode');
    $maksH = count($horizon) ? count($horizon) - 1 : 0;
    $labelH = fn ($m) => Angka::bulat($m).' menit';
@endphp

@section('isi')
    {{-- ================================================================ kanvas peta --}}
    <section class="kanvas" aria-labelledby="judul-kanvas" data-kanvas>
        <div class="kanvas-peta" id="peta-kanvas" tabindex="0" role="application" aria-label="Peta lintasan kapal dan prediksi"></div>

        <div class="melayang panel-kendali" id="panel-kendali">
            <div class="panel-kendali-kepala" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem">
                <div>
                    <p class="kicker">Telemetri berbasis peta</p>
                    <h1 id="judul-kanvas">Prediksi lintasan</h1>
                </div>
                <button type="button" class="tombol tombol-garis tombol-kecil panel-kendali-lipat" data-lipat-kendali aria-expanded="true" aria-controls="panel-kendali">Lipat</button>
            </div>

            @if ($adaContoh)
                <div>
                    <span class="label-kecil">Koridor</span>
                    <div class="sakelar sakelar-kecil" role="group" aria-label="Koridor">
                        @foreach (config('msife.koridor') as $k => $atur)
                            <button type="button" data-kanvas-koridor data-nilai="{{ $k }}" aria-pressed="{{ $k === $dataHalaman['koridor_awal'] ? 'true' : 'false' }}"
                                    @disabled(! $dataHalaman['koridor'][$k]['ada'])><span class="kunci w-{{ $k }}">{{ $atur['nama'] }}</span></button>
                        @endforeach
                    </div>
                </div>
                <div class="kolom">
                    <label class="label-kecil" for="kanvas-lintasan">Sampel lintasan kapal</label>
                    <select id="kanvas-lintasan"><option>Memuat...</option></select>
                </div>
                <div>
                    <span class="label-kecil">Titik awal prediksi</span>
                    <div class="navigasi-jendela">
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-jendela="-1" aria-label="Jendela sebelumnya">←</button>
                        <p id="kanvas-jendela" aria-live="polite">-</p>
                        <button type="button" class="tombol tombol-garis tombol-kecil" data-jendela="1" aria-label="Jendela berikutnya">→</button>
                    </div>
                </div>
                <fieldset>
                    <legend class="label-kecil">Layer</legend>
                    <div class="lapis-daftar">
                        <label><span class="kunci kunci-garis w-asli">Lintasan asli</span><input type="checkbox" data-lapis="asli" checked></label>
                        <label><span class="kunci kunci-putus w-mds_dtw">Prediksi MDS-DTW</span><input type="checkbox" data-lapis="mds_dtw" checked></label>
                        <label><span class="kunci kunci-titik w-fda_bfpca">Prediksi FDA-BFPCA</span><input type="checkbox" data-lapis="fda_bfpca" checked></label>
                        <label><span class="kunci kunci-putus w-cv">Kecepatan tetap</span><input type="checkbox" data-lapis="cv"></label>
                    </div>
                </fieldset>
                <p class="kecil redup">
                    Lintasan uji bersama dari notebook. Prediksi tiap horizon berasal dari model {{ collect($horizon)->map(fn ($m) => Angka::bulat($m))->implode(', ') }} menit
                    yang dilatih terpisah, dari konteks enam menit yang sama.
                </p>
            @else
                <p class="redup">Contoh prediksi belum ada di data notebook. Jalankan sel ekspor terbaru lalu impor hasilnya.</p>
            @endif
        </div>

        @if ($adaContoh)
            <div class="melayang pemutar" role="group" aria-label="Pemutar horizon">
                <button type="button" class="tombol tombol-ikon" data-putar aria-label="Putar proyeksi">▶</button>
                <div>
                    <input type="range" id="kanvas-horizon" min="0" max="{{ $maksH }}" step="1" value="{{ $maksH }}" aria-label="Horizon prediksi"
                           aria-valuetext="{{ $labelH(end($horizon) ?: 10) }}">
                    <div class="skala-langkah" aria-hidden="true">
                        @foreach ($horizon as $h) <span data-skala="{{ $loop->index }}">{{ Angka::bulat($h) }} mnt</span> @endforeach
                    </div>
                </div>
                <output id="kanvas-horizon-nilai" for="kanvas-horizon">{{ $labelH(end($horizon) ?: 10) }}</output>
            </div>

            <button type="button" class="melayang laci-tombol" data-laci-tombol aria-expanded="true" aria-controls="laci-telemetri" aria-label="Lipat telemetri">
                <span aria-hidden="true">›</span>
            </button>
            <aside class="melayang laci" id="laci-telemetri" aria-label="Telemetri galat">
                <div>
                    <span class="label-kecil">Telemetri <span class="tanda tanda-netral" id="tel-horizon">-</span></span>
                    <p class="kecil redup" id="tel-ket">-</p>
                </div>
                <div class="telemetri" aria-live="polite">
                    @foreach (['mds_dtw' => 'MDS-DTW', 'fda_bfpca' => 'FDA-BFPCA', 'cv' => 'Kecepatan tetap'] as $p => $nama)
                        <div class="telemetri-baris">
                            <div>
                                <span class="kunci w-{{ $p }} kecil">ADE {{ $nama }}</span>
                                <p class="telemetri-ket">FDE <span data-tel-fde="{{ $p }}">-</span>, rerata lintasan <span data-tel-rerata="{{ $p }}">-</span></p>
                            </div>
                            <p class="telemetri-angka"><span data-tel-ade="{{ $p }}">-</span><small>m</small></p>
                        </div>
                    @endforeach
                </div>
                <dl class="fakta kecil">
                    <dt>Klaster MDS-DTW / FDA-BFPCA</dt><dd id="tel-klaster">-</dd>
                    <dt>Perpindahan asli 10 menit</dt><dd id="tel-pindah">-</dd>
                    <dt>Jendela di lintasan ini</dt><dd id="tel-n">-</dd>
                </dl>
                <p class="kecil redup">Galat adalah jarak haversine dari posisi prediksi ke posisi asli. ADE dirata-ratakan sampai menit terpilih, sedangkan FDE diambil di menit terakhir.</p>
            </aside>
        @endif
    </section>

    {{-- ================================================================ riwayat prediksi --}}
    <div class="wadah">
        <section class="bagian" aria-labelledby="judul-daftar" style="margin-bottom: 4rem">
            <div class="kepala-baris" style="margin-bottom: 1.5rem">
                <div>
                    <p class="kicker">Data unggahan</p>
                    <h2 id="judul-daftar">Riwayat prediksi</h2>
                    <p class="redup" style="margin-top: 0.4rem">Hasil inferensi model terlatih pada data AIS yang diunggah pengelola.</p>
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
                            <p>Pilih model, unggah data AIS, lalu lihat hasilnya di peta.</p>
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
                    <table class="tabel">
                        <thead>
                        <tr>
                            <th>Data</th><th>Koridor</th><th class="angka">Lintasan</th><th class="angka">Jendela</th>
                            @foreach ($metode as $m) <th class="angka">ADE {{ $m['nama'] }}</th> @endforeach
                            <th class="angka">ADE kecepatan tetap</th><th>Dijalankan</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($daftar as $p)
                            <tr>
                                <th>
                                    <a href="{{ route('prediksi.show', $p) }}">{{ $p->judul }}</a>
                                    <div class="kecil redup">{{ $p->nama_masukan }}</div>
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
                <p class="panel-kaki">ADE dalam km, rata-rata semua jendela yang punya posisi asli.</p>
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
