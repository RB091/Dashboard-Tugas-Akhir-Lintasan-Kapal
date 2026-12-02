@extends('tata-letak.utama')

@section('judul', 'Prediksi baru')

@php
    $koridor = config('msife.koridor');
    $metode = config('msife.metode');
    $koridorAwal = old('koridor', request('koridor', array_key_first($koridor)));
    $sumberAwal = old('sumber', $berkasServer && ! old('sumber') && $model->contains('contoh', true) ? 'server' : 'unggah');
@endphp

@section('isi')
    <header class="kepala-halaman kepala-panel">
        <p class="kicker">Pengelola</p>
        <h1>Prediksi baru</h1>
        <p>
            Model Multi-Source Information Fusion Enhanced Network (MSIFE) terlatih memprediksi seluruh horizon sekaligus,
            misalnya 10 posisi tiap menit untuk model 10 menit,
            dari {{ data_get($model->first()?->metadata, 'seragam.panjang_sekuens', 6) }} titik terakhir berinterval 1 menit.
            Tidak ada pelatihan ulang. Satu kali jalan biasanya selesai dalam hitungan detik.
        </p>
    </header>

    @if ($model->isEmpty())
        <section class="bagian">
            <div class="kosong">
                <h3>Belum ada model terlatih</h3>
                <p>Unggah berkas <code>.pt</code> dari notebook, atau pasang contoh sintetis dengan <code>php artisan dashboard:contoh</code>.</p>
                <a class="tombol" href="{{ route('model.index') }}">Buka halaman model</a>
            </div>
        </section>
    @else
        <section class="bagian">
            <div class="panel">@include('komponen.status-layanan')</div>
        </section>

        <form method="post" action="{{ route('prediksi.store') }}" enctype="multipart/form-data" data-kirim-sekali data-teks-proses="Menjalankan model..." id="form-prediksi">
            @csrf

            <section class="bagian" aria-labelledby="judul-model">
                <h2 id="judul-model">1. Koridor dan model</h2>
                <p>
                    Pilih satu model untuk melihat prediksinya, atau dua model untuk membandingkan kedua pendekatan pada data yang sama.
                    Dua model hanya sebanding bila horizonnya sama, misalnya keduanya <code>msife 10 menit</code>.
                </p>
                <div class="panel formulir">
                    <fieldset>
                        <legend>Koridor</legend>
                        <div class="pilihan-radio">
                            @foreach ($koridor as $kk => $atur)
                                <label><input type="radio" name="koridor" value="{{ $kk }}" required @checked($koridorAwal === $kk)> {{ $atur['nama'] }}</label>
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="kisi kisi-2">
                        @foreach ($metode as $km => $atur)
                            <div class="kolom">
                                <label for="model-{{ $km }}"><span class="kunci kunci-bungkus w-{{ $km }}">Model {{ $atur['nama'] }}</span></label>
                                <select id="model-{{ $km }}" name="model[{{ $km }}]" data-pilih-model="{{ $km }}" @error("model.{$km}") aria-invalid="true" @enderror>
                                    <option value="">Tidak dipakai</option>
                                    @foreach ($model->where('metode', $km) as $m)
                                        <option value="{{ $m->id }}" data-koridor="{{ $m->koridor }}" data-aktif="{{ $m->aktif ? '1' : '0' }}"
                                            data-horizon="{{ $m->nLangkah() }}"
                                            data-klaster="{{ collect(data_get($m->metadata, 'klaster', []))->pluck('id')->implode(',') }}"
                                            @selected((string) old("model.{$km}") === (string) $m->id)>
                                            {{ $m->nama }} ({{ $m->namaKoridor() }}, {{ $m->labelHorizon() }}, {{ $m->jumlah_klaster }} klaster{{ $m->aktif ? ', bawaan' : '' }})
                                        </option>
                                    @endforeach
                                </select>
                                <label for="klaster-{{ $km }}" class="kecil" style="font-weight: 500; margin-top: 0.5rem">Paksa klaster tertentu (opsional)</label>
                                <input type="number" id="klaster-{{ $km }}" name="klaster[{{ $km }}]" min="0" step="1" value="{{ old("klaster.{$km}") }}" placeholder="otomatis">
                                <span class="bantu">
                                    Kosongkan agar klaster dibaca dari kolom <code>{{ $atur['kolom_klaster'] }}</code> di data.
                                    Bila kolom itu tidak ada, klaster dipilih dari galat hindcast terkecil.
                                </span>
                            </div>
                        @endforeach
                    </div>
                    <p class="kecil" data-info-horizon hidden></p>
                </div>
            </section>

            <section class="bagian" aria-labelledby="judul-data">
                <h2 id="judul-data">2. Data Automatic Identification System</h2>
                <p>
                    Berkas CSV dengan kolom <code>TimeStamp</code>, <code>Longitude</code>, dan <code>Latitude</code>. Sebaiknya sertakan juga
                    <code>trajectory_id</code>, Speed Over Ground (<code>SOG</code>), Course Over Ground (<code>COG</code>), serta 13 kolom
                    meteorologi dan oseanografi seperti di notebook. Nama umum seperti <code>lat</code>, <code>lon</code>, <code>created_at</code>,
                    dan <code>mmsi</code> untuk Maritime Mobile Service Identity dikenali otomatis.
                </p>
                <div class="panel formulir">
                    <fieldset>
                        <legend>Sumber data</legend>
                        <div class="pilihan-radio">
                            <label><input type="radio" name="sumber" value="unggah" @checked($sumberAwal === 'unggah')> Unggah berkas</label>
                            <label><input type="radio" name="sumber" value="server" @checked($sumberAwal === 'server') @disabled(! $berkasServer)> Berkas di server{{ $berkasServer ? '' : ' (belum ada)' }}</label>
                        </div>
                    </fieldset>

                    <div class="kolom" data-sumber="unggah">
                        <label for="berkas">Berkas data (.csv)</label>
                        <input type="file" id="berkas" name="berkas" accept=".csv,.txt,.tsv,.parquet" @error('berkas') aria-invalid="true" @enderror>
                        <span class="bantu">
                            Data yang jarak waktunya belum seragam diinterpolasi ke interval model dengan cara yang sama seperti di notebook.
                            Paling banyak {{ $bawaan['maks_lintasan'] }} lintasan per prediksi.
                        </span>
                    </div>

                    <div class="kolom" data-sumber="server">
                        <label for="berkas_server">Berkas di server</label>
                        <select id="berkas_server" name="berkas_server" @error('berkas_server') aria-invalid="true" @enderror>
                            @foreach ($berkasServer as $b)
                                <option value="{{ $b['path'] }}" @selected(old('berkas_server') === $b['path'])>
                                    {{ $b['nama'] }} ({{ $b['folder'] === config('msife.folder.contoh') ? 'contoh sintetis' : 'unggahan' }}, {{ \App\Support\Angka::ukuranBerkas($b['ukuran']) }})
                                </option>
                            @endforeach
                        </select>
                        <span class="bantu">Berisi berkas contoh dan data yang pernah diunggah.</span>
                    </div>
                </div>
            </section>

            <section class="bagian" aria-labelledby="judul-opsi">
                <h2 id="judul-opsi">3. Pengaturan</h2>
                <p>
                    Nilai bawaan sama dengan evaluasi di notebook. Jendela bergeser sejauh horizon sehingga tidak tumpang tindih.
                    Kapal disebut bergerak bila berpindah minimal 50 m per menit horizon, atau 500 m untuk 10 menit.
                </p>
                <div class="panel formulir">
                    <div class="kisi kisi-2">
                        <div class="kolom">
                            <label for="langkah">Jarak antarjendela (titik)</label>
                            <input type="number" id="langkah" name="langkah" min="1" max="720" step="1" value="{{ old('langkah', $bawaan['langkah']) }}" placeholder="sama dengan horizon" @error('langkah') aria-invalid="true" @enderror>
                            <span class="bantu">Kosongkan agar sama dengan horizon model (10 titik untuk model 10 menit). Satu titik = 1 menit.</span>
                        </div>
                        <div class="kolom">
                            <label for="ambang_gerak_m_per_menit">Ambang bergerak (m per menit)</label>
                            <input type="number" id="ambang_gerak_m_per_menit" name="ambang_gerak_m_per_menit" min="0" max="1000" step="1" value="{{ old('ambang_gerak_m_per_menit', $bawaan['ambang_gerak_m_per_menit']) }}" required>
                            <span class="bantu">Dikali panjang horizon: 50 m per menit berarti 500 m dalam 10 menit.</span>
                        </div>
                    </div>
                    <div class="kisi kisi-3">
                        <div class="kolom">
                            <label for="interpolasi">Interpolasi waktu</label>
                            <select id="interpolasi" name="interpolasi">
                                <option value="otomatis" @selected(old('interpolasi', 'otomatis') === 'otomatis')>Otomatis, hanya bila belum seragam</option>
                                <option value="selalu" @selected(old('interpolasi') === 'selalu')>Selalu</option>
                                <option value="tidak" @selected(old('interpolasi') === 'tidak')>Tidak pernah</option>
                            </select>
                        </div>
                        <div class="kolom">
                            <label for="subset">Saring subset</label>
                            <select id="subset" name="subset">
                                <option value="">Semua baris</option>
                                <option value="uji" @selected(old('subset') === 'uji')>Hanya subset uji</option>
                                <option value="validation" @selected(old('subset') === 'validation')>Hanya subset validasi</option>
                                <option value="training" @selected(old('subset') === 'training')>Hanya subset latih</option>
                            </select>
                            <span class="bantu">Berlaku bila data punya kolom <code>subset</code>.</span>
                        </div>
                        <div class="kolom">
                            <label for="judul">Judul (opsional)</label>
                            <input type="text" id="judul" name="judul" maxlength="120" value="{{ old('judul') }}" placeholder="memakai nama berkas">
                        </div>
                    </div>
                    <label class="centang">
                        <input type="checkbox" name="prakiraan_ujung" value="1" @checked(old('prakiraan_ujung', true))>
                        <span>Tambahkan prakiraan ke depan dari titik terakhir tiap lintasan (tanpa posisi aktual sebagai pembanding)</span>
                    </label>
                    <label class="centang">
                        <input type="checkbox" name="analisis_pengaruh" value="1" @checked(old('analisis_pengaruh'))>
                        <span>
                            Hitung pengaruh grup fitur (Course Over Ground, Speed Over Ground, serta meteorologi dan oseanografi) dengan importance permutasi seperti di notebook.
                            Model dijalankan ulang {{ $bawaan['n_ulang_pengaruh'] }} kali per grup, jadi prediksi lebih lama.
                        </span>
                    </label>
                </div>
            </section>

            <section class="bagian">
                <div class="aksi">
                    <button type="submit" class="tombol">Jalankan prediksi</button>
                    <a href="{{ route('prediksi.index') }}">Batal</a>
                </div>
            </section>
        </form>
    @endif
@endsection

@push('skrip')
    <script src="@aset('js/halaman/formulir.js')" defer></script>
    <script src="@aset('js/halaman/prediksi-buat.js')" defer></script>
@endpush
