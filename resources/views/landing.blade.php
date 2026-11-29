@extends('tata-letak.utama')

@section('judul', 'Beranda')
@section('deskripsi', 'Prediksi posisi kapal berbasis lintasan di Selat Sunda dan Selat Madura: perbandingan MDS-DTW dan FDA-BFPCA dalam kerangka IDCMSA-MSIFE.')
@section('kelas_isi', 'isi-penuh')
@section('kelas_body', 'tema-laut')

@php
    use App\Support\Angka;

    $kerangka = $meta['kerangka'] ?? [];
    $hari = data_get($meta, 'periode.hari', 31);
    $maksH = Angka::bulat(max($horizon ?: [10]));
    $daftarHorizon = collect($horizon)->map(fn ($m) => Angka::bulat($m))->implode(', ');
    $sunda = $koridor['sunda'] ?? [];
    $madura = $koridor['madura'] ?? [];
    $totalTitik = collect($koridor)->sum('titik');
    $juta = fn ($n, $d = 2) => Angka::desimal($n / 1e6, $d);
    $metode = config('msife.metode');
    $konteks = config('konteks');

    // Palet tema laut untuk visual Beranda: biru maritim (MDS-DTW) dan sea teal (FDA-BFPCA).
    $warnaLaut = ['mds_dtw' => '#1F4E79', 'fda_bfpca' => '#0F766E'];

    // Waffle 10 x 10 komposisi kelas AIS per titik (pembulatan sisa terbesar, seperti sel SMI notebook).
    $waffle = function (array $persen) {
        $kelas = ['A' => $persen['A'] ?? 0, 'B' => $persen['B'] ?? 0, '-' => $persen['Tidak diketahui'] ?? 0];
        $kotak = array_map(fn ($p) => (int) floor($p), $kelas);
        $sisa = 100 - array_sum($kotak);
        $pecahan = array_map(fn ($p) => $p - floor($p), $kelas);
        arsort($pecahan);
        foreach (array_slice(array_keys($pecahan), 0, max(0, $sisa)) as $k) {
            $kotak[$k]++;
        }
        $sel = [];
        foreach ($kotak as $k => $n) {
            $sel = array_merge($sel, array_fill(0, $n, $k));
        }

        return array_slice($sel, 0, 100);
    };
    $warnaKelas = ['A' => '#1F4E79', 'B' => '#D9822B', '-' => '#CBD5E1'];

    // Angka awal kartu perbandingan (koridor pertama, horizon terpanjang); JS memperbaruinya.
    $awal = collect($koridor)->first();
    $adeAwal = ['mds' => data_get($awal, 'pasangan.ADE_mds'), 'fda' => data_get($awal, 'pasangan.ADE_fda')];
    $fdaAwalUnggul = is_numeric($adeAwal['fda']) && is_numeric($adeAwal['mds']) && $adeAwal['fda'] < $adeAwal['mds'];

    $tahap = [
        1 => 'Komposisi titik AIS menurut kelas transponder',
        2 => 'Dari laporan tidak beraturan ke grid 1 menit',
        3 => 'Ukuran klaster tiap pendekatan',
        4 => 'ADE kapal bergerak pada data uji',
    ];
@endphp

@push('gaya-akhir')
    <link rel="stylesheet" href="@aset('css/laut.css')">
@endpush

@section('isi')
    {{-- ================================================================ 2. hero laut dan kartu perbandingan --}}
    <section class="laut-hero" aria-labelledby="judul-hero">
        <div class="laut-hero-atas" data-hero-latar>
        <div class="laut-hero-latar" aria-hidden="true">
            <svg class="hero-ocean-svg" viewBox="0 0 1440 720" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                <defs>
                    <radialGradient id="oceanGlow" cx="50%" cy="18%" r="62%">
                        <stop offset="0%" stop-color="#0EA5E9" stop-opacity="0.16" />
                        <stop offset="55%" stop-color="#14B8A6" stop-opacity="0.06" />
                        <stop offset="100%" stop-color="#0EA5E9" stop-opacity="0" />
                    </radialGradient>
                    {{-- stop-color disesuaikan untuk hero gelap agar busur tetap berpendar --}}
                    <linearGradient id="sundaArc" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#22D3EE" stop-opacity="0" />
                        <stop offset="45%" stop-color="#38BDF8" stop-opacity="0.55" />
                        <stop offset="100%" stop-color="#67E8F9" stop-opacity="0.95" />
                    </linearGradient>
                    <linearGradient id="maduraArc" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#D9822B" stop-opacity="0" />
                        <stop offset="55%" stop-color="#D9822B" stop-opacity="0.5" />
                        <stop offset="100%" stop-color="#F5B041" stop-opacity="0.9" />
                    </linearGradient>
                    <filter id="pendarBusur" x="-10%" y="-40%" width="120%" height="180%">
                        <feGaussianBlur stdDeviation="3.2" result="kabur"/>
                        <feMerge><feMergeNode in="kabur"/><feMergeNode in="SourceGraphic"/></feMerge>
                    </filter>
                </defs>

                <rect width="1440" height="720" fill="url(#oceanGlow)" />

                <g stroke="currentColor" stroke-opacity="0.06" stroke-width="1">
                    <line x1="240" y1="0" x2="240" y2="720" stroke-dasharray="4 8" />
                    <line x1="720" y1="0" x2="720" y2="720" stroke-dasharray="4 8" />
                    <line x1="1200" y1="0" x2="1200" y2="720" stroke-dasharray="4 8" />
                    <line x1="0" y1="220" x2="1440" y2="220" stroke-dasharray="4 8" />
                    <line x1="0" y1="480" x2="1440" y2="480" stroke-dasharray="4 8" />
                </g>

                <g stroke="currentColor" stroke-opacity="0.11" stroke-width="1.2" fill="none">
                    <path d="M-60 560 C110 510, 180 410, 290 360 C400 310, 420 200, 340 90 C280 10, 190 -30, 80 -40" />
                    <path d="M-80 620 C130 560, 225 450, 345 395 C465 340, 495 215, 405 85 C335 -15, 220 -55, 100 -60" stroke-opacity="0.08" />
                    <path d="M-40 490 C90 450, 140 375, 235 330 C325 288, 345 195, 280 110 C230 45, 160 15, 70 10" stroke-opacity="0.14" />
                </g>

                <g stroke="currentColor" stroke-opacity="0.11" stroke-width="1.2" fill="none">
                    <path d="M1500 130 C1330 165, 1240 245, 1140 315 C1040 385, 1030 500, 1135 600 C1210 672, 1340 700, 1480 715" />
                    <path d="M1520 75 C1305 115, 1195 210, 1085 288 C975 365, 965 505, 1085 625 C1170 710, 1320 735, 1495 755" stroke-opacity="0.08" />
                    <path d="M1480 205 C1355 235, 1280 295, 1200 355 C1120 415, 1110 495, 1195 570 C1255 625, 1360 650, 1480 660" stroke-opacity="0.14" />
                </g>

                <g filter="url(#pendarBusur)">
                    <path d="M-40 440 C160 360, 290 250, 470 215" stroke="url(#sundaArc)" stroke-width="2" stroke-linecap="round" />
                    <path d="M470 215 C540 202, 600 198, 665 186" stroke="#0284C7" stroke-width="1.6" stroke-dasharray="6 5" stroke-opacity="0.6" />
                    <path d="M470 215 C538 208, 602 212, 668 202" stroke="#14B8A6" stroke-width="1.6" stroke-dasharray="2 4" stroke-opacity="0.7" />
                    <path d="M464 209 L479 214 L465 222 L468 215 Z" fill="#67E8F9" />

                    <path d="M1480 480 C1270 430, 1150 320, 990 268" stroke="url(#maduraArc)" stroke-width="2" stroke-linecap="round" />
                    <path d="M990 268 C925 247, 865 242, 805 230" stroke="#D9822B" stroke-width="1.6" stroke-dasharray="6 5" stroke-opacity="0.6" />
                    <path d="M990 268 C928 256, 868 258, 808 248" stroke="#F59E0B" stroke-width="1.6" stroke-dasharray="2 4" stroke-opacity="0.7" />
                    <path d="M996 262 L981 266 L994 275 L992 268 Z" fill="#D9822B" />
                </g>

                <g stroke="currentColor" stroke-opacity="0.22" stroke-width="1.2">
                    <path d="M235 220 H245 M240 215 V225" />
                    <path d="M1195 220 H1205 M1200 215 V225" />
                    <path d="M235 480 H245 M240 475 V485" />
                    <path d="M1195 480 H1205 M1200 475 V485" />
                </g>
            </svg>

            <svg class="hero-wave-divider" viewBox="0 0 1440 96" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0 44 C260 88, 520 6, 810 42 C1080 76, 1280 28, 1440 46 V96 H0 Z" fill="#0284C7" fill-opacity="0.08" />
                <path d="M0 60 C310 18, 610 88, 940 52 C1170 28, 1330 58, 1440 48 V96 H0 Z" fill="#0EA5E9" fill-opacity="0.12" />
                <path d="M0 72 C340 42, 680 96, 1020 64 C1220 46, 1350 62, 1440 56 V96 H0 Z" fill="#F6FBFD" />
            </svg>
        </div>

        <div class="laut-hero-teks">
            <h1 id="judul-hero">Memetakan pergerakan kapal hingga <em>{{ $maksH }}&nbsp;menit</em> ke depan.</h1>
            <p class="hero-lead">
                Perbandingan MDS-DTW dan FDA-BFPCA untuk prediksi posisi kapal multi-horizon di Selat Sunda dan Selat Madura.
            </p>
            <div class="aksi">
                <a class="tombol-laut tombol-aqua" href="{{ route('beranda') }}">Buka Ringkasan</a>
                <a class="tombol-laut tombol-kaca" href="{{ route('prediksi.index') }}">Coba Prediksi</a>
            </div>
        </div>
        </div>

        {{-- kartu perbandingan utama: peta 60% dan kendali 40% --}}
        <div class="kartu-utama">
            <div class="kartu-utama-dalam">
                <div class="hero-peta-bingkai">
                    <div class="hero-peta" id="peta-hero" aria-hidden="true"></div>

                    <div class="hero-peta-koridor" role="group" aria-label="Pilih koridor">
                        <span class="label-kecil">Koridor</span>
                        <div class="sakelar sakelar-kecil sakelar-gelap">
                            @foreach ($koridor as $kunci => $k)
                                <button type="button" data-hero-koridor data-nilai="{{ $kunci }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $k['nama'] }}</button>
                            @endforeach
                        </div>
                    </div>

                    <ul class="hero-sumber" aria-label="Legenda peta">
                        <li><svg viewBox="0 0 24 6" width="24" height="6" aria-hidden="true"><line x1="0" y1="3" x2="24" y2="3" stroke="#7DA7C9" stroke-width="1.2" /></svg>Cuplikan lintasan klaster</li>
                        <li><svg viewBox="0 0 24 6" width="24" height="6" aria-hidden="true"><line x1="0" y1="3" x2="24" y2="3" stroke="#E0F2FE" stroke-width="2.4" stroke-linecap="round" /></svg>Lintasan uji riil</li>
                        <li><svg viewBox="0 0 24 6" width="24" height="6" aria-hidden="true"><line x1="0" y1="3" x2="24" y2="3" stroke="#38BDF8" stroke-width="2" stroke-dasharray="5 3" /></svg>Proyeksi MDS-DTW</li>
                        <li><svg viewBox="0 0 24 6" width="24" height="6" aria-hidden="true"><line x1="0" y1="3" x2="24" y2="3" stroke="#5EEAD4" stroke-width="2.2" stroke-dasharray="1.5 3.5" stroke-linecap="round" /></svg>Proyeksi FDA-BFPCA</li>
                    </ul>
                </div>

                <div class="hero-kendali" role="group" aria-labelledby="judul-kendali">
                    <h2 id="judul-kendali" class="hero-kendali-judul">Perbandingan metode</h2>

                    <div class="hero-horizon">
                        <div class="baris">
                            <label class="label-kecil" for="hero-horizon">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" aria-hidden="true">
                                    <circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.5" stroke-opacity="0.35" />
                                    <path d="M12 3.5A8.5 8.5 0 0 1 20.5 12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                                    <path d="M12 12L17.5 6.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                                    <circle cx="12" cy="12" r="2" fill="currentColor" />
                                </svg>
                                Horizon proyeksi
                            </label>
                            <output id="hero-horizon-nilai" for="hero-horizon">{{ $maksH }} menit</output>
                        </div>
                        <input type="range" id="hero-horizon" min="0" max="{{ max(count($horizon) - 1, 0) }}" step="1" value="{{ max(count($horizon) - 1, 0) }}"
                               aria-valuetext="{{ $maksH }} menit" style="--isi: 100%">
                        <div class="skala-langkah" aria-hidden="true">
                            @foreach ($horizon as $h) <span data-skala="{{ $loop->index }}">{{ Angka::bulat($h) }}</span> @endforeach
                        </div>
                    </div>

                    <div class="hero-metrik-deret">
                        <div class="hero-metrik {{ $fdaAwalUnggul ? '' : 'unggul' }}" data-hero-metrik="mds">
                            <p class="hero-metrik-label">MDS-DTW</p>
                            <p class="hero-metrik-angka"><span id="hero-ade-mds">{{ Angka::desimal($adeAwal['mds'], 3) }}</span><small>km</small></p>
                        </div>
                        <div class="hero-metrik {{ $fdaAwalUnggul ? 'unggul' : '' }}" data-hero-metrik="fda">
                            <p class="hero-metrik-label">FDA-BFPCA</p>
                            <p class="hero-metrik-angka"><span id="hero-ade-fda">{{ Angka::desimal($adeAwal['fda'], 3) }}</span><small>km</small></p>
                        </div>
                    </div>

                    <div class="hero-kurva-bingkai">
                        <svg id="hero-kurva" viewBox="0 0 320 128" role="img" aria-label="ADE kapal bergerak MDS-DTW dan FDA-BFPCA menurut horizon pada koridor terpilih"></svg>
                        <div class="hero-kurva-legenda" aria-hidden="true">
                            <span><i style="background: {{ $warnaLaut['mds_dtw'] }}"></i>MDS-DTW</span>
                            <span><i style="background: {{ $warnaLaut['fda_bfpca'] }}"></i>FDA-BFPCA</span>
                        </div>
                    </div>
                    <p class="hero-ade" id="hero-ade" aria-live="polite">ADE kapal bergerak pada uji berpasangan {{ $utama }}.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ================================================================ 3. lokasi kajian --}}
    <section class="laut-bagian" aria-labelledby="judul-lokasi">
        <div class="laut-wadah">
            <header class="laut-judul">
                <p class="laut-kicker">Lokasi kajian</p>
                <h2 id="judul-lokasi">{{ $konteks['alasan']['judul'] }}</h2>
                <p>{{ implode(' ', $konteks['alasan']['kalimat']) }}</p>
            </header>

            <div class="lokasi-kisi">
                @foreach ($koridor as $kunci => $k)
                    @php $p = $konteks['koridor'][$kunci] ?? null; @endphp
                    @continue(! $p)
                    <article class="lokasi-kartu lokasi-{{ $kunci }}" style="--w: {{ $k['warna'] }}" aria-labelledby="lokasi-{{ $kunci }}">
                        <h3 id="lokasi-{{ $kunci }}">{{ $k['nama'] }}</h3>
                        <p class="lokasi-pil">
                            @if ($kunci === 'sunda')
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true">
                                    <path d="M12 4V20" stroke="currentColor" stroke-width="1.5" stroke-dasharray="3 3" stroke-opacity="0.55" />
                                    <path d="M7 19V5M7 5L4.5 7.5M7 5L9.5 7.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                    <path d="M17 5V19M17 19L14.5 16.5M17 19L19.5 16.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            @else
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true">
                                    <path d="M3 9C5.5 6.5 8.5 6.5 11 9C13.5 11.5 16.5 11.5 19 9C20 8 20.6 7.4 21 7" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                                    <path d="M3 15C5.5 12.5 8.5 12.5 11 15C13.5 17.5 16.5 17.5 19 15C20 14 20.6 13.4 21 13" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-opacity="0.7" />
                                    <circle cx="17.5" cy="18.5" r="2" stroke="currentColor" stroke-width="1.4" stroke-opacity="0.55" />
                                </svg>
                            @endif
                            {{ $p['regulasi_singkat'] }}
                        </p>
                        <p class="lokasi-angka">{{ $p['kartu']['angka'] ?? $p['sorotan']['angka'] }}</p>
                        <p class="lokasi-ket">{{ $p['kartu']['ket'] ?? $p['sorotan']['ket'] }}</p>
                        <ul class="lokasi-daftar">
                            @foreach ($p['ringkas'] as $baris)
                                <li>
                                    <svg viewBox="0 0 16 16" width="15" height="15" fill="none" aria-hidden="true">
                                        <path d="M3.2 8.4L6.4 11.6L12.8 4.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                    {{ $baris }}
                                </li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>
            <p class="laut-rujukan">
                Rujukan {{ collect(array_merge($konteks['alasan']['sumber'], ['BPS (2020-2024)']))->unique()->implode(', ') }}.
                Profil lengkap tiap perairan ada di halaman <a href="{{ route('koridor') }}">Koridor</a>.
            </p>
        </div>
    </section>

    {{-- ================================================================ 4. alur riset (scrollytelling) --}}
    <section class="laut-bagian" aria-labelledby="judul-alur">
        <div class="laut-wadah">
            <header class="laut-judul">
                <p class="laut-kicker">Alur riset</p>
                <h2 id="judul-alur">Dari {{ $juta($totalTitik) }} juta titik AIS ke prediksi multi-horizon</h2>
                <p>Empat babak pengolahan data. Gulir atau klik tahap untuk melihat perubahan di panel kanan.</p>
            </header>

            <div class="laut-alur" data-alur>
                <div class="laut-alur-teks">
                    <div class="laut-babak-slot">
                        <article class="laut-babak aktif" data-babak="1">
                            <span class="laut-babak-no" aria-hidden="true">01</span>
                            <h3><button type="button" data-babak-ke="1">{{ $juta($totalTitik) }} juta titik AIS mentah</button></h3>
                            <p>
                                Laporan AIS {{ Angka::bulat($hari) }} hari dari dua koridor. Selat Sunda didominasi transponder Kelas A,
                                sedangkan Selat Madura memuat lebih banyak Kelas B yang tidak mengirim Navstatus, ROT, dan SMI.
                            </p>
                            <ul class="laut-kpi">
                                <li><strong>{{ $juta($sunda['titik'] ?? 0) }} jt</strong>Selat Sunda, {{ Angka::bulat($sunda['mmsi'] ?? null) }} kapal</li>
                                <li><strong>{{ $juta($madura['titik'] ?? 0) }} jt</strong>Selat Madura, {{ Angka::bulat($madura['mmsi'] ?? null) }} kapal</li>
                            </ul>
                        </article>
                    </div>

                    <div class="laut-babak-slot">
                        <article class="laut-babak" data-babak="2">
                            <span class="laut-babak-no" aria-hidden="true">02</span>
                            <h3><button type="button" data-babak-ke="2">Interpolasi ke grid {{ Angka::bulat(($kerangka['interval_s'] ?? 60) / 60) }} menit</button></h3>
                            <p>
                                Laporan AIS datang dengan jeda yang tidak beraturan. Di Selat Sunda, rata-rata jeda Kelas A
                                {{ Angka::desimal(data_get($sunda, 'jeda.A.rata_menit'), 1) }} menit dan Kelas B
                                {{ Angka::desimal(data_get($sunda, 'jeda.B.rata_menit'), 1) }} menit. Tiap segmen lintasan lalu
                                diinterpolasi Hermite kubik ke grid waktu seragam.
                            </p>
                            <ul class="laut-kpi">
                                <li><strong>{{ Angka::bulat(data_get($sunda, 'lintasan.untuk_model')) }}</strong>lintasan Sunda</li>
                                <li><strong>{{ Angka::bulat(data_get($madura, 'lintasan.untuk_model')) }}</strong>lintasan Madura</li>
                            </ul>
                        </article>
                    </div>

                    <div class="laut-babak-slot">
                        <article class="laut-babak" data-babak="3">
                            <span class="laut-babak-no" aria-hidden="true">03</span>
                            <h3><button type="button" data-babak-ke="3">Pengelompokan: MDS-DTW vs FDA-BFPCA</button></h3>
                            <p>
                                MDS-DTW mengukur jarak antarlintasan sebagai deret waktu. FDA-BFPCA memperlakukan lintasan sebagai fungsi kontinu.
                                Keduanya meringkas tiap lintasan menjadi titik dua dimensi sebelum dikelompokkan IDCMSA.
                            </p>
                            <ul class="laut-kpi">
                                @foreach ($koridor as $k)
                                    <li><strong>{{ Angka::bulat(data_get($k, 'embedding.mds_dtw.n_klaster')) }} vs {{ Angka::bulat(data_get($k, 'embedding.fda_bfpca.n_klaster')) }}</strong>klaster {{ str_replace('Selat ', '', $k['nama']) }}</li>
                                @endforeach
                            </ul>
                        </article>
                    </div>

                    <div class="laut-babak-slot">
                        <article class="laut-babak" data-babak="4">
                            <span class="laut-babak-no" aria-hidden="true">04</span>
                            <h3><button type="button" data-babak-ke="4">Prediksi multi-horizon MSIFE</button></h3>
                            <p>
                                Satu model per klaster dan per horizon memprediksi seluruh posisi {{ $daftarHorizon }} menit sekaligus.
                                Kedua pendekatan lalu diuji berpasangan pada lintasan uji yang sama.
                            </p>
                            <ul class="laut-kpi">
                                @foreach ($koridor as $k)
                                    @if ($b = $k['pasangan'])
                                        <li>
                                            <strong>{{ Angka::desimal($b['ADE_fda'], 3) }} / {{ Angka::desimal($b['ADE_mds'], 3) }} km</strong>
                                            ADE FDA-BFPCA dan MDS-DTW {{ $utama }} di {{ $k['nama'] }}{{ $k['dm'] ? ', uji DM p '.Angka::nilaiP($k['dm']['p']) : '' }}
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                        </article>
                    </div>
                </div>

                <div class="laut-panggung-kolom">
                    <div class="laut-panggung">
                        <div class="laut-panggung-kepala" aria-hidden="true">
                            <span class="laut-panggung-no" data-panggung-no>01</span>
                            <span data-panggung-judul>{{ $tahap[1] }}</span>
                        </div>

                        <div class="laut-panggung-isi" data-panggung>
                            {{-- adegan 1: komposisi kelas AIS --}}
                            <figure class="adegan aktif" data-adegan="1">
                                <figcaption class="tersembunyi-visual">{{ $tahap[1] }}</figcaption>
                                <div class="adegan-isi">
                                    <svg viewBox="0 0 460 252" role="img" aria-label="Waffle 100 kotak komposisi kelas AIS Selat Sunda dan Selat Madura">
                                        @foreach (['sunda', 'madura'] as $i => $kunci)
                                            @php $sel = $waffle($koridor[$kunci]['kelas_titik_persen'] ?? []); $x0 = 10 + $i * 240; @endphp
                                            <text x="{{ $x0 }}" y="16" font-family="Manrope, Segoe UI, Arial, sans-serif" font-weight="700" font-size="16" fill="{{ $koridor[$kunci]['warna'] }}">{{ $koridor[$kunci]['nama'] }}</text>
                                            @foreach ($sel as $j => $kelas)
                                                <rect x="{{ $x0 + ($j % 10) * 20 }}" y="{{ 28 + intdiv($j, 10) * 20 }}" width="17" height="17" rx="4" fill="{{ $warnaKelas[$kelas] }}"/>
                                            @endforeach
                                            <text class="sumbu-svg" x="{{ $x0 }}" y="248" font-size="12" fill="#475569">Kelas A {{ Angka::persen($koridor[$kunci]['titik_a_persen'], 1) }}, Kelas B {{ Angka::persen($koridor[$kunci]['titik_b_persen'], 1) }}</text>
                                        @endforeach
                                    </svg>
                                    <div class="laut-legenda">
                                        <span><i style="background: {{ $warnaKelas['A'] }}"></i>Kelas A</span>
                                        <span><i style="background: {{ $warnaKelas['B'] }}"></i>Kelas B</span>
                                        <span><i style="background: {{ $warnaKelas['-'] }}"></i>Tidak diketahui</span>
                                    </div>
                                    <p class="adegan-ket">Satu kotak mewakili 1% titik AIS di dalam batas koridor.</p>
                                </div>
                            </figure>

                            {{-- adegan 2: interpolasi --}}
                            <figure class="adegan" data-adegan="2">
                                <figcaption class="tersembunyi-visual">{{ $tahap[2] }}</figcaption>
                                <div class="adegan-isi">
                                    <svg viewBox="0 0 460 210" role="img" aria-label="Skema interpolasi: titik laporan AIS yang jaraknya tidak seragam menjadi titik berjarak 1 menit">
                                        <text x="0" y="24" font-size="12" fill="#475569">Laporan AIS asli</text>
                                        <line x1="0" y1="56" x2="460" y2="56" stroke="#DCE8F0"/>
                                        @foreach ([18, 41, 112, 139, 151, 236, 318, 402, 441] as $x)
                                            <line x1="{{ $x }}" y1="56" x2="{{ $x }}" y2="146" stroke="#CBD5E1" stroke-dasharray="2 4"/>
                                            <circle cx="{{ $x }}" cy="56" r="6" fill="#1F4E79"/>
                                        @endforeach
                                        <line x1="0" y1="146" x2="460" y2="146" stroke="#DCE8F0"/>
                                        @for ($x = 18; $x <= 441; $x += 47)
                                            <circle cx="{{ $x }}" cy="146" r="5" fill="#fff" stroke="#0284C7" stroke-width="2"/>
                                        @endfor
                                        <text x="0" y="190" font-size="12" fill="#475569">Grid 1 menit setelah interpolasi Hermite kubik</text>
                                    </svg>
                                    <dl class="laut-fakta">
                                        @foreach ($koridor as $k)
                                            <div>
                                                <dt>{{ $k['nama'] }}, titik asli ke interpolasi</dt>
                                                <dd><span class="num">{{ $juta(data_get($k, 'lintasan.titik_asli', 0)) }} jt</span> ke <span class="num">{{ $juta(data_get($k, 'lintasan.titik_interpolasi', 0)) }} jt</span></dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                </div>
                            </figure>

                            {{-- adegan 3: ukuran klaster --}}
                            <figure class="adegan" data-adegan="3">
                                <figcaption class="tersembunyi-visual">{{ $tahap[3] }}</figcaption>
                                <div class="adegan-isi">
                                    <svg viewBox="0 0 460 250" role="img" aria-label="Batang bertumpuk ukuran klaster MDS-DTW dan FDA-BFPCA untuk kedua koridor">
                                        @php $baris = 0; @endphp
                                        @foreach ($koridor as $kunci => $k)
                                            @foreach (['mds_dtw', 'fda_bfpca'] as $m)
                                                @php
                                                    $uk = data_get($k, "embedding.{$m}.klaster", []);
                                                    $tot = array_sum($uk) ?: 1;
                                                    $y = 14 + $baris * 60;
                                                    $x = 0;
                                                    $baris++;
                                                @endphp
                                                <text x="0" y="{{ $y }}" font-size="12.5" fill="#0B2545" font-weight="600">{{ $metode[$m]['nama'] }}<tspan dx="8" font-weight="400" fill="#475569">{{ $k['nama'] }}</tspan></text>
                                                <text class="sumbu-svg" x="460" y="{{ $y }}" font-size="12" fill="#475569" text-anchor="end">{{ count($uk) }} klaster, {{ Angka::durasi(data_get($k, "embedding.{$m}.waktu_detik")) }}</text>
                                                @foreach ($uk as $j => $n)
                                                    @php $w = $n / $tot * 460; @endphp
                                                    <rect x="{{ round($x, 2) }}" y="{{ $y + 8 }}" width="{{ max(round($w - 1.5, 2), 0.8) }}" height="24" rx="3"
                                                          fill="{{ $warnaLaut[$m] }}" fill-opacity="{{ max(0.25, 1 - $j * 0.09) }}"><title>Klaster {{ $j + 1 }}: {{ Angka::bulat($n) }} lintasan</title></rect>
                                                    @php $x += $w; @endphp
                                                @endforeach
                                            @endforeach
                                        @endforeach
                                    </svg>
                                    <div class="laut-legenda">
                                        <span><i style="background: {{ $warnaLaut['mds_dtw'] }}"></i>MDS-DTW</span>
                                        <span><i style="background: {{ $warnaLaut['fda_bfpca'] }}"></i>FDA-BFPCA</span>
                                    </div>
                                    <p class="adegan-ket">Waktu mencakup perhitungan jarak DTW untuk MDS-DTW serta pemulusan B-spline dan BFPCA untuk FDA-BFPCA.</p>
                                </div>
                            </figure>

                            {{-- adegan 4: galat menurut horizon --}}
                            <figure class="adegan" data-adegan="4">
                                <figcaption class="tersembunyi-visual">{{ $tahap[4] }}</figcaption>
                                <div class="adegan-isi">
                                    @if ($grafik)
                                        <svg viewBox="0 0 {{ $grafik['lebar'] }} {{ $grafik['tinggi'] }}" role="img"
                                             aria-label="Grafik garis ADE kapal bergerak MDS-DTW dan FDA-BFPCA menurut horizon untuk kedua koridor">
                                            @foreach ($grafik['sumbuY'] as $t)
                                                <line x1="{{ $grafik['kiri'] }}" x2="{{ $grafik['lebar'] - $grafik['kanan'] }}" y1="{{ $t['y'] }}" y2="{{ $t['y'] }}" stroke="#E2EDF5"/>
                                                <text class="sumbu-svg" x="{{ $grafik['kiri'] - 8 }}" y="{{ $t['y'] + 4 }}" text-anchor="end" font-size="11" fill="#475569">{{ Angka::desimal($t['label'], 1) }}</text>
                                            @endforeach
                                            @foreach ($grafik['sumbuX'] as $t)
                                                <text class="sumbu-svg" x="{{ $t['x'] }}" y="{{ $grafik['tinggi'] - $grafik['bawah'] + 20 }}" text-anchor="middle" font-size="11" fill="#475569">{{ Angka::bulat($t['label']) }} mnt</text>
                                            @endforeach
                                            @foreach ($grafik['garis'] as $g)
                                                <polyline points="{{ collect($g['titik'])->map(fn ($p) => $p['x'].','.$p['y'])->implode(' ') }}"
                                                          fill="none" stroke="{{ $g['warna'] }}" stroke-width="2.25" @if ($g['putus']) stroke-dasharray="6 4" @endif/>
                                                @foreach ($g['titik'] as $p)
                                                    <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="3.5" fill="{{ $g['putus'] ? '#fff' : $g['warna'] }}" stroke="{{ $g['warna'] }}" stroke-width="1.75">
                                                        <title>{{ $g['label'] }}, {{ Angka::bulat($p['menit']) }} menit: {{ Angka::desimal($p['nilai'], 3) }} km</title>
                                                    </circle>
                                                @endforeach
                                            @endforeach
                                        </svg>
                                        <div class="laut-legenda">
                                            @foreach ($koridor as $kunci => $k) <span><i style="background: {{ $k['warna'] }}"></i>{{ $k['nama'] }}</span> @endforeach
                                            <span><i class="garis-penuh"></i>MDS-DTW</span>
                                            <span><i class="garis-putus"></i>FDA-BFPCA</span>
                                        </div>
                                    @endif
                                </div>
                            </figure>
                        </div>

                        <div class="laut-panggung-tab" role="group" aria-label="Pilih tahap alur riset">
                            @foreach ($tahap as $no => $judul)
                                <button type="button" data-babak-ke="{{ $no }}" aria-pressed="{{ $no === 1 ? 'true' : 'false' }}" title="{{ $judul }}">{{ str_pad($no, 2, '0', STR_PAD_LEFT) }}</button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ================================================================ 5. daftar isi --}}
    <section class="laut-bagian" aria-labelledby="judul-indeks">
        <div class="laut-wadah">
            <header class="laut-judul">
                <p class="laut-kicker">Daftar isi</p>
                <h2 id="judul-indeks">Jelajahi dashboard</h2>
            </header>
            <div class="indeks-kartu">
                <ol class="indeks">
                    @foreach ([
                        ['beranda', 'Ringkasan', 'Hasil uji berpasangan horizon '.$utama.', angka utama per koridor, dan galat menurut horizon.'],
                        ['koridor', 'Koridor', 'Profil perairan, peta, kualitas data, kelas AIS, MMSI ganda, serta Navstatus dan SMI.'],
                        ['perbandingan', 'Perbandingan metode', 'MDS-DTW dan FDA-BFPCA pada horizon 1-10 menit dalam satu panggung yang tersinkron.'],
                        ['prediksi.index', 'Prediksi', 'Kanvas peta berisi lintasan uji riil, prediksi kedua pendekatan, dan telemetri galat.'],
                    ] as $i => [$rute, $judul, $ket])
                        <li>
                            <a href="{{ route($rute) }}">
                                <span class="indeks-no">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="indeks-judul">{{ $judul }}</span>
                                <span class="indeks-ket">{{ $ket }}</span>
                                <span class="indeks-panah" aria-hidden="true">
                                    <svg class="ikon-haluan" viewBox="0 0 20 20" width="18" height="18" fill="none" aria-hidden="true">
                                        <path d="M3 3.5L18 10L3 16.5L7 10L3 3.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="miter" />
                                    </svg>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>

    {{-- ================================================================ 6. banner penutup laut dalam --}}
    <section class="laut-cta-bagian" aria-labelledby="judul-cta">
        <div class="laut-cta">
            <div class="laut-cta-isi">
                <h2 id="judul-cta">Telusuri hasil lengkap dua koridor</h2>
                <p>Bandingkan karakteristik perairan, evaluasi uji statistik, dan simulasi lintasan kapal pada halaman dashboard.</p>
                <div class="aksi">
                    <a class="tombol-laut tombol-aqua" href="{{ route('beranda') }}">Buka Ringkasan</a>
                    <a class="tombol-laut tombol-kaca" href="{{ route('prediksi.index') }}">Coba Prediksi</a>
                </div>
            </div>
        </div>
    </section>
@endsection

@include('komponen.pustaka-peta')
@include('komponen.data', ['data' => $dataHalaman])

@push('skrip')
    <script src="@aset('js/halaman/landing.js')" defer></script>
@endpush
