@extends('tata-letak.utama')

@section('judul', 'Data notebook')

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/prediksi.css')">
@endpush

@section('isi')
    <header class="kepala-halaman kepala-panel">
        <p class="kicker">Pengelola</p>
        <h1>Data notebook</h1>
        <p>
            Halaman Ringkasan, Koridor, dan Perbandingan membaca satu berkas JSON. Bila notebook dijalankan ulang,
            perbarui angkanya dari sini tanpa mengubah kode.
        </p>
    </header>

    <section class="bagian" aria-labelledby="judul-sumber">
        <h2 id="judul-sumber">Sumber yang sedang dipakai</h2>
        <div class="panel">
            @if ($sumber['jenis'] === 'impor')
                <p>
                    <strong>Bawaan project ditambah hasil impor</strong> tanggal {{ $sumber['diperbarui']->translatedFormat('j F Y H.i') }}.
                    Bagian yang diimpor: {{ implode(', ', $sumber['bagian']) }}.
                </p>
            @else
                <p>
                    <strong>Bawaan project</strong> (<code>database/data/hasil_notebook.json</code>), disalin dari keluaran sel
                    {{ $meta['sumber'] ?? 'notebook' }} versi {{ $meta['versi_data'] ?? '-' }}.
                </p>
            @endif

            <div class="gulir" style="margin-top: 1rem">
                <table class="tabel">
                    <thead><tr><th>Bagian opsional</th>@foreach (config('msife.koridor') as $atur)<th>{{ $atur['nama'] }}</th>@endforeach</tr></thead>
                    <tbody>
                    <tr>
                        <th>Hasil uji tiap horizon (1, 3, 5, 10 menit)</th>
                        @foreach ($tersedia as $t) <td>{{ $t['horizon'] ? $t['horizon'].' horizon' : 'belum diekspor' }}</td> @endforeach
                    </tr>
                    <tr>
                        <th>Uji berpasangan kedua pendekatan</th>
                        @foreach ($tersedia as $t) <td>{{ $t['pasangan'] ? 'ada' : 'belum tersedia' }}</td> @endforeach
                    </tr>
                    <tr>
                        <th>Uji Diebold-Mariano</th>
                        @foreach ($tersedia as $t) <td>{{ $t['uji_dm'] ? $t['uji_dm'].' horizon' : 'belum tersedia' }}</td> @endforeach
                    </tr>
                    <tr>
                        <th>Permutational Multivariate Analysis of Variance dan of Dispersion pada data uji</th>
                        @foreach ($tersedia as $t) <td>{{ $t['uji_permanova'] ? 'ada' : 'belum tersedia' }}</td> @endforeach
                    </tr>
                    <tr>
                        <th>Galat tiap menit, horizon {{ $utama }}</th>
                        @foreach ($tersedia as $t) <td>{{ $t['kurva'] ? 'ada' : 'belum diekspor' }}</td> @endforeach
                    </tr>
                    <tr>
                        <th>Cuplikan lintasan per klaster untuk peta</th>
                        @foreach ($tersedia as $t) <td>{{ $t['lintasan_klaster'] ? 'ada' : 'belum diekspor' }}</td> @endforeach
                    </tr>
                    </tbody>
                </table>
            </div>
            <p class="panel-kaki">
                Bagian ini dihitung oleh sel ekspor dalam satu sesi, meliputi semua horizon, uji berpasangan, dan Closest Point of Approach.
                Karena itu bagian ini baru lengkap setelah sel ekspor dijalankan. Data lama berinterval 10 detik tidak cocok dengan struktur ini.
            </p>
            <div class="aksi" style="margin-top: 1rem">
                <a href="{{ route('data.unduh') }}">Unduh data yang sedang dipakai (JSON)</a>
                @if ($sumber['jenis'] === 'impor')
                    <form method="post" action="{{ route('data.destroy') }}" data-konfirmasi="Buang hasil impor dan kembali ke data bawaan project?">
                        @csrf @method('delete')
                        <button type="submit" class="tombol-teks tombol-bahaya">Kembalikan ke bawaan</button>
                    </form>
                @endif
            </div>
        </div>
    </section>

    <section class="bagian" aria-labelledby="judul-impor">
        <h2 id="judul-impor">Perbarui dari notebook</h2>
        <div class="kisi kisi-2 rata-atas">
            <div class="panel">
                <h3>Langkah</h3>
                <ol style="margin: 0.6rem 0 0; padding-left: 1.2rem; display: grid; gap: 0.5rem">
                    <li>Buka <code>notebook/ekspor_dashboard.py</code> di folder project, salin isinya ke sel baru di akhir notebook.</li>
                    <li>
                        Jalankan dulu sel definisi fungsi (Konfigurasi sampai Analisis Lanjutan, fungsi Perbandingan, dan fungsi Closest Point of Approach),
                        lalu sel ekspor. Sel itu memuat model <code>.pt</code> hasil <code>simpan_hasil()</code> dan data parquet 60 detik,
                        lalu menghitung ulang semua horizon. Atur <code>SUMBER</code>, <code>DIR_MODELLING</code>, dan
                        <code>FOLDER_EKSPOR</code> di awal sel bila lokasinya berbeda.
                    </li>
                    <li>Unggah <code>hasil_notebook.json</code> di formulir sebelah.</li>
                    <li>Berkas <code>lintasan_uji_*.csv</code> di folder yang sama bisa langsung dipakai di halaman Prediksi baru.</li>
                </ol>
                <p class="panel-kaki">Isi berkas boleh sebagian. Bagian yang ada menimpa bawaan, sedangkan bagian lain tetap memakai bawaan.</p>
            </div>
            <div class="panel">
                <h3>Unggah hasil ekspor</h3>
                <form method="post" action="{{ route('data.store') }}" enctype="multipart/form-data" class="formulir" data-kirim-sekali>
                    @csrf
                    <div class="kolom">
                        <label for="berkas">Berkas hasil_notebook.json</label>
                        <input type="file" id="berkas" name="berkas" accept=".json,application/json" required @error('berkas') aria-invalid="true" @enderror>
                    </div>
                    <div class="aksi"><button type="submit" class="tombol">Impor data</button></div>
                </form>
            </div>
        </div>
    </section>
@endsection

@push('skrip')
    <script src="@aset('js/halaman/formulir.js')" defer></script>
@endpush
