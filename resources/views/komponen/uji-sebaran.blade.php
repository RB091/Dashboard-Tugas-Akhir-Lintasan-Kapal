{{--
    Kartu tahap 1 uji statistik: Permutational Multivariate Analysis of Variance (pusat sebaran) dan
    Permutational Multivariate Analysis of Dispersion (keragaman) antara subset uji kedua pendekatan satu koridor.
    Butuh: $kunci, $nama, $uji (bagian perbandingan.<koridor> yang memuat uji_permanova).
    Opsional: $lengkap (tabel semua varian jarak Dynamic Time Warping).
--}}
@php
    use App\Support\Angka;
    use App\Support\UjiStatistik;

    $sb = UjiStatistik::sebaran($uji ?? []);
    $r = $sb['utama'];
    $lengkap = $lengkap ?? false;
    $tanda = fn (bool $sig) => $sig
        ? '<span class="tanda tanda-signifikan">Signifikan</span>'
        : '<span class="tanda tanda-tidak">Tidak signifikan</span>';
    $nUji = $r ? (int) ($r['n_mds_dtw'] ?? 0) + (int) ($r['n_fda_bfpca'] ?? 0) : 0;
    // label jarak dari notebook, misalnya "DTW ternormalisasi", ditulis lengkap
    $jarak = fn ($j) => $j ? str_replace('DTW', 'Dynamic Time Warping', $j) : 'Dynamic Time Warping';
@endphp
<article class="panel uji-kartu" aria-labelledby="uji-sebaran-{{ $kunci }}">
    <div class="uji-kepala">
        <h3 id="uji-sebaran-{{ $kunci }}" class="kunci w-{{ $kunci }}">{{ $nama }}</h3>
        <x-info label="Cara membaca uji">Taraf signifikansi 5%. Nilai p di atas 0,05 berarti subset uji kedua pendekatan tidak berbeda bermakna.</x-info>
    </div>

    @if ($sb['tersedia'])
        @php [$simpulan, $sumber] = UjiStatistik::kesimpulanSebaran($r); @endphp
        <p class="uji-simpulan">{{ $simpulan }}</p>
        <dl class="uji-metrik">
            <div class="uji-baris">
                <dt>Permutational Multivariate Analysis of Variance <small>menguji pergeseran pusat sebaran</small></dt>
                <dd class="uji-angka">
                    <span>pseudo-F <span class="num">{{ Angka::desimal($r['pseudo_F'] ?? null, 3) }}</span>@if (is_numeric($r['pseudo_F'] ?? null) && $r['pseudo_F'] < 0)<x-info label="Tentang pseudo-F negatif">Nilai pseudo-F negatif muncul karena jarak Dynamic Time Warping bukan jarak Euclidean. Jumlah kuadrat dalam kelompok bisa melebihi jumlah kuadrat totalnya, artinya perbedaan antarkelompok sangat kecil.</x-info>@endif</span>
                    @if (is_numeric($r['R2'] ?? null))
                        <span>R² <span class="num">{{ Angka::desimal($r['R2'], 4) }}</span></span>
                    @endif
                    <span>nilai p <span class="num">{{ Angka::nilaiP($r['p_permanova']) }}</span></span>
                </dd>
                <dd>{!! $tanda($r['permanova_signifikan']) !!}</dd>
            </div>
            <div class="uji-baris">
                <dt>Permutational Multivariate Analysis of Dispersion <small>menguji kesamaan keragaman</small></dt>
                <dd class="uji-angka">
                    <span>F <span class="num">{{ Angka::desimal($r['F_permdisp'] ?? null, 3) }}</span></span>
                    <span>nilai p <span class="num">{{ Angka::nilaiP($r['p_permdisp']) }}</span></span>
                </dd>
                <dd>{!! $tanda($r['permdisp_signifikan']) !!}</dd>
            </div>
        </dl>
        <p class="uji-catatan">
            {{ $sumber }}
            Uji memakai jarak {{ $jarak($r['jarak'] ?? null) }} dengan <span class="num">{{ Angka::bulat($sb['n_permutasi']) }}</span> permutasi{!! $nUji > 0 ? ' pada <span class="num">'.e(Angka::bulat($nUji)).'</span> lintasan uji' : '' !!}.
        </p>
        @if ($lengkap && collect($sb['baris'])->skip(1)->contains(fn ($b) => is_numeric($b['pseudo_F'] ?? null) && $b['pseudo_F'] < 0))
            <p class="uji-catatan">Pseudo-F negatif pada tabel di bawah wajar untuk jarak Dynamic Time Warping yang bukan jarak Euclidean.</p>
        @endif

        @if ($lengkap && count($sb['baris']) > 1)
            <div class="gulir" style="margin-top: 0.9rem">
                <table class="tabel tabel-rapat tabel-uji">
                    <thead>
                    <tr>
                        <th rowspan="2" scope="col">Jarak</th>
                        <th colspan="2" scope="colgroup">Permutational Multivariate Analysis of Variance</th>
                        <th colspan="2" scope="colgroup">Permutational Multivariate Analysis of Dispersion</th>
                    </tr>
                    <tr><th class="angka" scope="col">pseudo-F</th><th class="angka" scope="col">nilai p</th><th class="angka" scope="col">F</th><th class="angka" scope="col">nilai p</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($sb['baris'] as $b)
                        <tr>
                            <th>{{ isset($b['jarak']) ? $jarak($b['jarak']) : Angka::KOSONG }}</th>
                            <td class="angka">{{ Angka::desimal($b['pseudo_F'] ?? null, 3) }}</td>
                            <td class="angka">{{ Angka::nilaiP($b['p_permanova']) }}</td>
                            <td class="angka">{{ Angka::desimal($b['F_permdisp'] ?? null, 3) }}</td>
                            <td class="angka">{{ Angka::nilaiP($b['p_permdisp']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @else
        <p class="uji-simpulan">Hasil uji belum tersedia untuk koridor ini.</p>
        <dl class="uji-metrik">
            <div class="uji-baris">
                <dt>Permutational Multivariate Analysis of Variance <small>menguji pergeseran pusat sebaran</small></dt>
                <dd class="uji-angka"><span>pseudo-F <span class="num">{{ Angka::KOSONG }}</span></span><span>nilai p <span class="num">{{ Angka::KOSONG }}</span></span></dd>
                <dd><span class="tanda tanda-tidak">Belum diuji</span></dd>
            </div>
            <div class="uji-baris">
                <dt>Permutational Multivariate Analysis of Dispersion <small>menguji kesamaan keragaman</small></dt>
                <dd class="uji-angka"><span>F <span class="num">{{ Angka::KOSONG }}</span></span><span>nilai p <span class="num">{{ Angka::KOSONG }}</span></span></dd>
                <dd><span class="tanda tanda-tidak">Belum diuji</span></dd>
            </div>
        </dl>
        <p class="uji-catatan">
            {{ $sb['catatan'] ?? 'Sel uji kesetaraan di notebook belum menghasilkan keluaran.' }}
            @if ($sb['n_permutasi'])
                Rancangan uji memakai <span class="num">{{ Angka::bulat($sb['n_permutasi']) }}</span> permutasi pada matriks jarak Dynamic Time Warping.
            @endif
        </p>
    @endif
</article>
