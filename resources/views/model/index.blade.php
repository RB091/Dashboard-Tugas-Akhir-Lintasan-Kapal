@extends('tata-letak.utama')

@section('judul', 'Model terlatih')

@php
    use App\Support\Angka;
    $koridor = config('msife.koridor');
    $metode = config('msife.metode');
    $ekstensi = '.'.implode(', .', config('msife.unggah.ekstensi_model'));
@endphp

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/halaman/prediksi.css')">
@endpush

@section('isi')
    <header class="kepala-halaman kepala-panel">
        <p class="kicker">Pengelola</p>
        <h1>Model terlatih</h1>
        <p>
            Berkas model hasil notebook dipakai apa adanya untuk inferensi, tanpa pelatihan ulang di sini. Satu berkas berisi
            satu model Multi-Source Information Fusion Enhanced Network (MSIFE) per klaster untuk satu koridor dan satu pendekatan.
        </p>
    </header>

    <section class="bagian" aria-labelledby="judul-layanan">
        <h2 id="judul-layanan">Layanan inferensi</h2>
        <div class="panel">
            @include('komponen.status-layanan')
        </div>
    </section>

    <section class="bagian" aria-labelledby="judul-daftar">
        <h2 id="judul-daftar">Model yang tersedia</h2>
        <p>Model bertanda bawaan otomatis terpilih saat membuat prediksi untuk koridor dan pendekatannya.</p>

        @if ($daftar->isEmpty())
            <div class="kosong">
                <h3>Belum ada model</h3>
                <p>
                    Unggah berkas <code>{{ $ekstensi }}</code> hasil <code>torch.save</code> di notebook lewat formulir di bawah,
                    atau pasang contoh sintetis dengan <code>php artisan dashboard:contoh</code> untuk mencoba alurnya.
                </p>
            </div>
        @else
            @foreach ($koridor as $kk => $aturKoridor)
                @continue(! $daftar->has($kk))
                <div class="panel">
                    <h3><span class="kunci w-{{ $kk }}">{{ $aturKoridor['nama'] }}</span></h3>
                    <div class="gulir">
                        <table class="tabel">
                            <thead>
                            <tr><th>Nama</th><th>Pendekatan</th><th>Horizon</th><th class="angka">Klaster</th><th>Arsitektur</th><th class="angka">Ukuran</th><th>Diunggah</th><th>Tindakan</th></tr>
                            </thead>
                            <tbody>
                            @foreach ($daftar[$kk] as $m)
                                <tr>
                                    <th>
                                        <a href="{{ route('model.show', $m) }}">{{ $m->nama }}</a>
                                        <div class="aksi" style="gap: 0.4rem; margin-top: 0.3rem">
                                            @if ($m->aktif) <span class="tanda tanda-aktif">bawaan</span> @endif
                                            @if ($m->contoh) <span class="tanda tanda-contoh">contoh sintetis</span> @endif
                                            @unless ($m->berkasAda()) <span class="tanda tanda-netral">berkas hilang</span> @endunless
                                        </div>
                                    </th>
                                    <td><span class="kunci kunci-bungkus w-{{ $m->metode }}">{{ $m->namaMetode() }}</span></td>
                                    <td class="nowrap">{{ $m->labelHorizon() }}</td>
                                    <td class="angka">{{ $m->jumlah_klaster }}</td>
                                    <td>
                                        @if ($m->seragam('n_layer') !== null)
                                            Bidirectional Long Short-Term Memory {{ $m->seragam('n_layer') }} lapis, hidden {{ $m->seragam('hidden_size') }}
                                        @else
                                            <span>berbeda antarklaster</span>
                                        @endif
                                    </td>
                                    <td class="angka">{{ $m->ukuranTerbaca() }}</td>
                                    <td class="nowrap">{{ $m->created_at->translatedFormat('j M Y') }}</td>
                                    <td>
                                        <div class="aksi">
                                            @unless ($m->aktif)
                                                <form method="post" action="{{ route('model.aktifkan', $m) }}">
                                                    @csrf
                                                    <button type="submit" class="tombol-teks">Jadikan bawaan</button>
                                                </form>
                                            @endunless
                                            <form method="post" action="{{ route('model.destroy', $m) }}" data-konfirmasi="Hapus model &quot;{{ $m->nama }}&quot; beserta berkasnya?">
                                                @csrf @method('delete')
                                                <button type="submit" class="tombol-teks tombol-bahaya">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        @endif
    </section>

    <section class="bagian" aria-labelledby="judul-unggah">
        <h2 id="judul-unggah">Unggah model</h2>
        <p>
            Notebook menyimpan model dengan <code>simpan_hasil()</code>, yaitu <code>torch.save(mk, ...)</code> per percobaan, misalnya
            <code>sunda_msife_10_menit.pt</code>. Satu berkas berisi satu horizon; unggah horizon yang sama untuk kedua pendekatan
            agar keduanya bisa dibandingkan. Berkas diperiksa layanan Python sebelum disimpan: isinya harus tensor, angka, dan
            array numpy saja. Model format lama (rekursif, interval 10 detik) ditolak.
        </p>

        <div class="kisi kisi-2 rata-atas">
            <div class="panel">
                <h3>Dari komputer ini</h3>
                <form method="post" action="{{ route('model.store') }}" enctype="multipart/form-data" class="formulir" data-kirim-sekali>
                    @csrf
                    <div class="kolom">
                        <label for="berkas">Berkas model ({{ $ekstensi }})</label>
                        <input type="file" id="berkas" name="berkas" accept="{{ $ekstensi }}" required @error('berkas') aria-invalid="true" @enderror>
                        <span class="bantu">Batas unggah PHP saat ini {{ $batasUnggah['upload_max_filesize'] }} per berkas.</span>
                    </div>
                    <fieldset>
                        <legend>Koridor</legend>
                        <div class="pilihan-radio">
                            @foreach ($koridor as $kk => $atur)
                                <label><input type="radio" name="koridor" value="{{ $kk }}" required @checked(old('koridor') === $kk)> {{ $atur['nama'] }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend>Pendekatan embedding</legend>
                        <div class="pilihan-radio">
                            @foreach ($metode as $km => $atur)
                                <label><input type="radio" name="metode" value="{{ $km }}" required @checked(old('metode') === $km)> {{ $atur['nama'] }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="kolom">
                        <label for="nama">Nama tampilan</label>
                        <input type="text" id="nama" name="nama" value="{{ old('nama') }}" maxlength="120" placeholder="adam + 6 layer">
                        <span class="bantu">Kosongkan untuk memakai nama berkas.</span>
                    </div>
                    <div class="kolom">
                        <label for="catatan">Catatan</label>
                        <textarea id="catatan" name="catatan" maxlength="1000">{{ old('catatan') }}</textarea>
                    </div>
                    <label class="centang"><input type="checkbox" name="aktifkan" value="1" @checked(old('aktifkan', true))> Jadikan model bawaan untuk koridor dan pendekatan ini</label>
                    <div class="aksi"><button type="submit" class="tombol">Unggah dan periksa</button></div>
                </form>
            </div>

            <div class="panel">
                <h3>Dari folder storage server</h3>
                <p>
                    Untuk berkas besar, salin langsung ke server (misalnya dengan <code>scp</code>) ke folder
                    <code>{{ $folderModel }}</code>, lalu daftarkan di sini.
                </p>
                @error('daftarkan') <p class="salah">{{ $message }}</p> @enderror

                @if ($belumTerdaftar->isEmpty())
                    <p>Tidak ada berkas model yang belum terdaftar di folder itu.</p>
                @else
                    @foreach ($belumTerdaftar as $b)
                        <form method="post" action="{{ route('model.daftarkan') }}" class="formulir" style="padding: 0.9rem 0; border-top: 1px solid var(--garis-halus)" data-kirim-sekali>
                            @csrf
                            <input type="hidden" name="berkas" value="{{ $b['path'] }}">
                            <p><strong>{{ $b['nama'] }}</strong> <span class="kecil">({{ Angka::ukuranBerkas($b['ukuran']) }})</span></p>
                            <div class="kisi kisi-2">
                                <div class="kolom">
                                    <label for="koridor-{{ $loop->index }}">Koridor</label>
                                    <select id="koridor-{{ $loop->index }}" name="koridor" required>
                                        @foreach ($koridor as $kk => $atur)
                                            <option value="{{ $kk }}" @selected(str_contains($b['nama'], $kk))>{{ $atur['nama'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="kolom">
                                    <label for="metode-{{ $loop->index }}">Pendekatan</label>
                                    <select id="metode-{{ $loop->index }}" name="metode" required>
                                        @foreach ($metode as $km => $atur)
                                            <option value="{{ $km }}" @selected(str_contains(strtolower($b['nama']), explode('_', $km)[0]))>{{ $atur['nama'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="aksi"><button type="submit" class="tombol tombol-garis tombol-kecil">Daftarkan berkas ini</button></div>
                        </form>
                    @endforeach
                @endif
            </div>
        </div>
    </section>
@endsection

@push('skrip')
    <script src="@aset('js/halaman/formulir.js')" defer></script>
@endpush
