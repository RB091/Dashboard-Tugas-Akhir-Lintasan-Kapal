@extends('tata-letak.utama')

@section('judul', 'Masuk')

@section('isi')
    <header class="kepala-halaman kepala-panel">
        <p class="kicker">Pengelola</p>
        <h1>Masuk sebagai pengelola</h1>
        <p>Pengelola dapat mengunggah model terlatih, menjalankan prediksi, dan memperbarui data notebook. Halaman lain terbuka tanpa masuk.</p>
    </header>

    <section class="bagian">
        <div class="panel masuk-kotak">
            <form method="post" action="{{ route('masuk') }}" class="formulir">
                @csrf
                <div class="kolom">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                           @error('email') aria-invalid="true" @enderror>
                </div>
                <div class="kolom">
                    <label for="password">Kata sandi</label>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <label class="centang"><input type="checkbox" name="ingat" value="1"> Tetap masuk di perangkat ini</label>
                <div class="aksi"><button type="submit" class="tombol">Masuk</button></div>
            </form>
        </div>
        <p class="panel-kaki">Akun pengelola dibuat dari terminal server dengan <code>php artisan dashboard:admin</code>.</p>
    </section>
@endsection
