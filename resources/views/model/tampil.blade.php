@extends('tata-letak.utama')

@section('judul', $model->nama)

@php
    use App\Support\Angka;
    $meta = $model->metadata ?? [];
    $klaster = collect($meta['klaster'] ?? []);
    $fitur = $meta['fitur'] ?? [];
@endphp

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/prediksi.css')">
@endpush

@section('isi')
    <header class="kepala-baris kepala-panel">
        <div class="kepala-halaman">
            <p class="kicker">Pengelola, model terlatih</p>
            <h1>{{ $model->nama }}</h1>
            <p>
                <span class="kunci w-{{ $model->koridor }}">{{ $model->namaKoridor() }}</span>,
                <span class="kunci kunci-bungkus w-{{ $model->metode }}">{{ $model->namaMetode() }}</span>
                @if ($model->aktif) <span class="tanda tanda-aktif">bawaan</span> @endif
                @if ($model->contoh) <span class="tanda tanda-contoh">contoh sintetis</span> @endif
            </p>
        </div>
        <div class="aksi">
            <a class="tombol" href="{{ route('prediksi.create', ['koridor' => $model->koridor]) }}">Buat prediksi</a>
            @unless ($model->aktif)
                <form method="post" action="{{ route('model.aktifkan', $model) }}">@csrf
                    <button type="submit" class="tombol tombol-garis">Jadikan bawaan</button>
                </form>
            @endunless
        </div>
    </header>

    @if ($model->contoh)
        <div class="pesan pesan-awas">
            Model ini dilatih pada lintasan sintetis hanya untuk mencoba alur dashboard. Angkanya bukan hasil penelitian.
        </div>
    @endif
    @unless ($model->berkasAda())
        <div class="pesan pesan-galat">Berkas <code>{{ $model->berkas }}</code> tidak ada lagi di storage. Unggah ulang model ini.</div>
    @endunless

    <section class="bagian" aria-labelledby="judul-isi-berkas">
        <h2 id="judul-isi-berkas">Isi berkas</h2>
        <div class="kisi kisi-2 rata-atas">
            <div class="panel">
                <h3>Berkas</h3>
                <dl class="fakta">
                    <dt>Nama asli</dt><dd>{{ $model->nama_asli }}</dd>
                    <dt>Lokasi di storage</dt><dd>{{ $model->berkas }}</dd>
                    <dt>Ukuran</dt><dd>{{ $model->ukuranTerbaca() }}</dd>
                    <dt>SHA-256</dt><dd><code>{{ substr($model->sha256, 0, 16) }}</code></dd>
                    <dt>Diunggah</dt><dd>{{ $model->created_at->translatedFormat('j F Y H.i') }}</dd>
                    <dt>Jumlah model klaster</dt><dd>{{ $model->jumlah_klaster }}</dd>
                </dl>
                @if ($model->catatan) <p class="panel-kaki">{{ $model->catatan }}</p> @endif
            </div>
            <div class="panel">
                <h3>Konfigurasi</h3>
                @if ($meta)
                    <dl class="fakta">
                        <dt>Konteks masukan</dt>
                        <dd>{{ $model->seragam('panjang_sekuens') ?? 'berbeda' }} titik, tiap {{ Angka::bulat($model->seragam('interval_s')) }} detik</dd>
                        <dt>Horizon prediksi</dt>
                        <dd>{{ $model->labelHorizon() }} ({{ $model->nLangkah() ?? '?' }} langkah sekaligus, prediksi langsung)</dd>
                        <dt>Stride jendela latih</dt><dd>{{ $model->seragam('langkah_jendela') ?? 'tidak tercatat' }}</dd>
                        <dt>Jumlah fitur</dt><dd>{{ count($fitur) }}</dd>
                        <dt>Fusi fitur</dt><dd>self-attention {{ $model->seragam('n_head') ?? '?' }} head, dimensi {{ $model->seragam('d_model') ?? '?' }}</dd>
                        <dt>Bidirectional Long Short-Term Memory</dt><dd>{{ $model->seragam('n_layer') ?? '?' }} lapis, hidden {{ $model->seragam('hidden_size') ?? '?' }}</dd>
                        <dt>Keluaran</dt><dd>Lapisan terhubung penuh dengan {{ ($model->nLangkah() ?? 0) * 2 ?: '?' }} nilai (Δ bujur dan Δ lintang tiap menit, dijumlah kumulatif)</dd>
                        <dt>Optimizer saat dilatih</dt><dd>{{ $model->seragam('optimizer') ?? 'berbeda' }}, laju belajar {{ Angka::desimal($model->seragam('lr'), 4) }}</dd>
                    </dl>
                    <details class="panel-kaki">
                        <summary>Daftar {{ count($fitur) }} fitur masukan</summary>
                        <p>{{ implode(', ', $fitur) }}</p>
                    </details>
                @else
                    <p>Metadata belum tersedia. Jalankan layanan inferensi lalu unggah ulang model.</p>
                @endif
            </div>
        </div>
    </section>

    @if ($klaster->isNotEmpty())
        <section class="bagian" aria-labelledby="judul-klaster">
            <h2 id="judul-klaster">Model per klaster</h2>
            <p>Tiap klaster punya bobot dan batas normalisasi sendiri. Saat prediksi, lintasan dilayani model klasternya.</p>

            <div class="panel">
                <h3>Loss pelatihan</h3>
                <p>Riwayat loss yang tersimpan di dalam berkas, satu garis per klaster. Sumbu tegak memakai skala logaritmik.</p>
                <div class="grafik"><canvas id="grafik-loss" role="img" aria-label="Riwayat loss pelatihan tiap klaster"></canvas></div>
            </div>

            <div class="panel">
                <div class="gulir">
                    <table class="tabel tabel-rapat">
                        <thead>
                        <tr>
                            <th class="angka">Klaster</th><th class="angka">Epoch terpilih</th><th class="angka">Average Displacement Error validasi (km)</th>
                            <th class="angka">Parameter</th><th>Rentang bujur data latih</th><th>Rentang lintang data latih</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($klaster as $k)
                            <tr>
                                <th class="angka">{{ $k['id'] }}</th>
                                <td class="angka">{{ $k['epoch'] ?? Angka::KOSONG }}</td>
                                <td class="angka">@desimal($k['skor_validasi_km'] ?? null, 4)</td>
                                <td class="angka">@angka($k['n_parameter'] ?? null)</td>
                                <td>{{ Angka::bujur($k['rentang_lon'][0]) }} sampai {{ Angka::bujur($k['rentang_lon'][1]) }}</td>
                                <td>{{ Angka::lintang($k['rentang_lat'][0]) }} sampai {{ Angka::lintang($k['rentang_lat'][1]) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    <section class="bagian">
        <div class="aksi">
            <a href="{{ route('model.index') }}">Kembali ke daftar model</a>
            <form method="post" action="{{ route('model.destroy', $model) }}" data-konfirmasi="Hapus model &quot;{{ $model->nama }}&quot; beserta berkasnya?">
                @csrf @method('delete')
                <button type="submit" class="tombol-teks tombol-bahaya">Hapus model ini</button>
            </form>
        </div>
    </section>
@endsection

@include('komponen.data', ['data' => ['klaster' => $klaster->map(fn ($k) => ['id' => $k['id'], 'epoch' => $k['epoch'] ?? null, 'loss' => $k['riwayat_loss'] ?? []])->values()]])

@push('skrip')
    <script src="@aset('js/halaman/formulir.js')" defer></script>
    <script src="@aset('js/halaman/model-tampil.js')" defer></script>
@endpush
