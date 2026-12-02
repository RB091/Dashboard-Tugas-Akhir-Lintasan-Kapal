{{-- Uji Kolmogorov-Smirnov ciri lintasan uji kedua pendekatan (sel uji KS di notebook). Butuh $ks, opsional $metode. --}}
@php
    use App\Support\Angka;
    $metode = $metode ?? config('msife.metode');
    $namaCiri = [
        'n_titik' => 'Jumlah titik',
        'durasi_menit' => 'Durasi (menit)',
        'sog_rata' => 'Speed Over Ground rata-rata (knot)',
        'proporsi_diam' => 'Proporsi diam (Speed Over Ground di bawah 0,5 knot)',
    ];
    $baris = data_get($ks, 'variabel', is_array($ks) && array_is_list($ks) ? $ks : []);
@endphp
<div class="panel">
    <div class="panel-kepala">
        <div>
            <h3>Ciri lintasan kedua subset uji
                <x-info label="Tentang uji Kolmogorov-Smirnov">Uji Kolmogorov-Smirnov mengasumsikan pengamatan saling bebas, padahal titik dalam satu lintasan saling berkaitan. Karena itu tabel ini hanya pelengkap deskriptif.</x-info></h3>
            <p>
                Median ciri sederhana lintasan uji kedua pendekatan sebagai gambaran awal. Kesetaraan subset uji disimpulkan dari
                uji di <a href="{{ route('koridor') }}#judul-uji-sebaran">halaman Koridor</a>.
            </p>
        </div>
    </div>
    @if ($baris)
        <div class="gulir">
            <table class="tabel tabel-rapat tabel-lebar">
                <thead>
                <tr>
                    <th>Median ciri lintasan uji</th>
                    <th class="angka"><span class="kepala-metode w-mds_dtw">{{ $metode['mds_dtw']['nama'] }}</span></th>
                    <th class="angka"><span class="kepala-metode w-fda_bfpca">{{ $metode['fda_bfpca']['nama'] }}</span></th>
                    <th class="angka">Statistik Kolmogorov-Smirnov</th>
                    <th class="angka">Nilai p</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($baris as $r)
                    <tr>
                        <th>{{ $namaCiri[$r['variabel']] ?? $r['variabel'] }}</th>
                        <td class="angka">@desimal($r['median_mds'], in_array($r['variabel'], ['n_titik', 'durasi_menit'], true) ? 0 : 2)</td>
                        <td class="angka">@desimal($r['median_fda'], in_array($r['variabel'], ['n_titik', 'durasi_menit'], true) ? 0 : 2)</td>
                        <td class="angka">@desimal($r['statistik'] ?? null, 3)</td>
                        <td class="angka">{{ Angka::nilaiP($r['p']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if (data_get($ks, 'n_mds'))
            <p class="panel-kaki">
                Subset uji {{ $metode['mds_dtw']['nama'] }} berisi @angka(data_get($ks, 'n_mds')) lintasan.
                Subset uji {{ $metode['fda_bfpca']['nama'] }} berisi @angka(data_get($ks, 'n_fda')) lintasan.
                Sebanyak @angka(data_get($ks, 'lintasan_sama')) lintasan ada di keduanya dan menjadi dasar uji berpasangan.
            </p>
        @endif
    @else
        <p>Data ciri lintasan uji belum tersedia untuk koridor ini.</p>
    @endif
</div>
