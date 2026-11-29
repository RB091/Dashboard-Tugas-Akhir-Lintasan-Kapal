{{-- Uji Kolmogorov-Smirnov ciri lintasan uji kedua pendekatan (sel uji KS di notebook). Butuh $ks. --}}
@php
    use App\Support\Angka;
    $namaCiri = ['n_titik' => 'Jumlah titik', 'durasi_menit' => 'Durasi (menit)', 'sog_rata' => 'SOG rata-rata (knot)', 'proporsi_diam' => 'Proporsi diam (SOG < 0,5 knot)'];
    $baris = data_get($ks, 'variabel', is_array($ks) && array_is_list($ks) ? $ks : []);
@endphp
<div class="panel">
    <h3>Apakah kedua subset uji setara?</h3>
    <p>
        Tiap pendekatan membagi lintasan 80/10/10 per klasternya sendiri, jadi subset ujinya berbeda.
        Uji Kolmogorov-Smirnov membandingkan sebaran ciri lintasan uji keduanya. Nilai p yang besar berarti tidak berbeda nyata.
        Uji PERMANOVA dan PERMDISP atas bentuk lintasan ada di <a href="{{ route('koridor') }}#judul-uji-sebaran">halaman Koridor</a>.
    </p>
    @if ($baris)
        <div class="gulir">
            <table class="tabel tabel-rapat">
                <thead><tr><th>Median ciri lintasan uji</th><th class="angka">MDS-DTW</th><th class="angka">FDA-BFPCA</th><th class="angka">D</th><th class="angka">p</th></tr></thead>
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
                Subset uji MDS-DTW berisi @angka(data_get($ks, 'n_mds')) lintasan dan FDA-BFPCA berisi @angka(data_get($ks, 'n_fda')) lintasan.
                Sebanyak @angka(data_get($ks, 'lintasan_sama')) lintasan ada di keduanya dan menjadi dasar uji berpasangan.
            </p>
        @endif
    @else
        <p class="redup">Uji KS belum diekspor untuk koridor ini.</p>
    @endif
</div>
