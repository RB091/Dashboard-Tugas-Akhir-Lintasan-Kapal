<!doctype html>
<html lang="id" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="dasar-aset" content="{{ rtrim(asset(''), '/') }}">
    <title>@yield('judul', 'Ringkasan') ({{ config('app.name') }})</title>
    @hasSection('deskripsi')<meta name="description" content="@yield('deskripsi')">@endif
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    {{-- Tipografi: Manrope (judul, navigasi, angka utama) dan Source Sans 3 (isi, tabel, grafik, data). --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400..800&family=Source+Sans+3:wght@400..700&display=swap">
    @stack('gaya')
    <link rel="stylesheet" href="@aset('css/app.css')">
    @stack('gaya-akhir')
</head>
<body class="@yield('kelas_body')">
<a class="lompat" href="#isi">Lompat ke isi</a>

@php
    $menuUtama = [
        ['landing', 'landing', 'Beranda'],
        ['beranda', 'beranda', 'Ringkasan'],
        ['koridor', 'koridor', 'Koridor'],
        ['perbandingan', 'perbandingan', 'Perbandingan metode'],
        ['prediksi.index', 'prediksi.*', 'Prediksi'],
        ['risiko', 'risiko', 'Risiko Tabrakan'],
    ];
@endphp
<header class="atas">
    <div class="atas-dalam">
        <a class="merek" href="{{ route('landing') }}" aria-label="Dashboard Analisis, ke Beranda">
            <strong>Dashboard Analisis</strong>
            {{-- metadata dataset sebagai teks biasa; pemisah tegak digambar CSS, bukan karakter --}}
            <span class="merek-meta"><span>Data Automatic Identification System</span><span>Selat Sunda dan Selat Madura</span></span>
        </a>

        <nav class="pil-nav" aria-label="Halaman utama" data-pil-nav>
            <ul>
                <li class="pil-indikator" aria-hidden="true" data-pil-indikator></li>
                @foreach ($menuUtama as [$rute, $pola, $label])
                    <li><a href="{{ route($rute) }}" @if (request()->routeIs($pola)) aria-current="page" @endif>{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="atas-kanan">
            @auth
                <details class="menu-pengelola" data-menu-pengelola>
                    <summary>Pengelola</summary>
                    <div class="menu-pengelola-isi">
                        <p class="menu-nama">Masuk sebagai {{ auth()->user()->name }}</p>
                        <a href="{{ route('model.index') }}" @if (request()->routeIs('model.*')) aria-current="page" @endif>Model terlatih</a>
                        <a href="{{ route('data.index') }}" @if (request()->routeIs('data.*')) aria-current="page" @endif>Data notebook</a>
                        <a href="{{ route('prediksi.create') }}" @if (request()->routeIs('prediksi.create')) aria-current="page" @endif>Prediksi baru</a>
                        <div class="menu-pemisah" role="separator"></div>
                        <form method="post" action="{{ route('keluar') }}">
                            @csrf
                            <button type="submit">Keluar</button>
                        </form>
                    </div>
                </details>
            @else
                <a class="tautan-pengelola" href="{{ route('login') }}" title="Masuk sebagai pengelola">Pengelola</a>
            @endauth
        </div>
    </div>
</header>

<main class="isi @yield('kelas_isi')" id="isi">
    @include('komponen.pesan')
    @yield('isi')
</main>

<footer class="kaki-global">
    <div class="kaki-global-dalam">
        <p>Seluruh isi Dashboard disusun berdasarkan Laporan Tugas Akhir</p>
        {{-- halaman yang sudah menampilkan akses login di kontennya tidak mengulangnya di kaki --}}
        @guest
            @unless (View::hasSection('kaki_tanpa_masuk'))
                <a href="{{ route('login') }}">Masuk sebagai pengelola</a>
            @endunless
        @endguest
    </div>
</footer>

@stack('data')
<script src="@aset('vendor/chartjs/chart.umd.min.js')" defer></script>
@stack('pustaka')
<script src="@aset('js/inti.js')" defer></script>
<script src="@aset('js/kerangka.js')" defer></script>
@stack('skrip')
</body>
</html>
