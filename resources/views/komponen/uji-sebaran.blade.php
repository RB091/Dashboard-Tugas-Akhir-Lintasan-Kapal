{{--
    Kartu tahap 1 uji statistik: PERMANOVA (pusat sebaran) dan PERMDISP (dispersi) antara subset uji
    MDS-DTW dan subset uji FDA-BFPCA satu koridor.
    Butuh: $kunci, $nama, $uji (bagian perbandingan.<koridor> yang memuat uji_permanova).
    Opsional: $lengkap (tabel semua varian jarak DTW).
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
@endphp
<article class="panel uji-kartu" aria-labelledby="uji-sebaran-{{ $kunci }}">
    <div class="uji-kepala">
        <h3 id="uji-sebaran-{{ $kunci }}" class="kunci w-{{ $kunci }}">{{ $nama }}</h3>
        <span class="tanda tanda-netral">PERMANOVA dan PERMDISP</span>
    </div>

    @if ($sb['tersedia'])
        @php [$simpulan, $sumber] = UjiStatistik::kesimpulanSebaran($r); @endphp
        <p class="uji-simpulan">{{ $simpulan }}</p>
        <dl class="uji-metrik">
            <div class="uji-baris">
                <dt>PERMANOVA <small>pusat sebaran</small></dt>
                <dd class="uji-angka">
                    <span>pseudo-F <span class="num">{{ Angka::desimal($r['pseudo_F'] ?? null, 3) }}</span></span>
                    @if (is_numeric($r['R2'] ?? null))
                        <span>R² <span class="num">{{ Angka::desimal($r['R2'], 4) }}</span></span>
                    @endif
                    <span>p <span class="num">{{ Angka::nilaiP($r['p_permanova']) }}</span></span>
                </dd>
                <dd>{!! $tanda($r['permanova_signifikan']) !!}</dd>
            </div>
            <div class="uji-baris">
                <dt>PERMDISP <small>dispersi</small></dt>
                <dd class="uji-angka">
                    <span>F <span class="num">{{ Angka::desimal($r['F_permdisp'] ?? null, 3) }}</span></span>
                    <span>p <span class="num">{{ Angka::nilaiP($r['p_permdisp']) }}</span></span>
                </dd>
                <dd>{!! $tanda($r['permdisp_signifikan']) !!}</dd>
            </div>
        </dl>
        <p class="uji-catatan">
            {{ $sumber }}
            Uji memakai jarak {{ $r['jarak'] ?? 'DTW' }} dengan <span class="num">{{ Angka::bulat($sb['n_permutasi']) }}</span> permutasi{!! $nUji > 0 ? ' pada <span class="num">'.e(Angka::bulat($nUji)).'</span> lintasan uji' : '' !!}.
        </p>

        @if (collect($lengkap ? $sb['baris'] : [$r])->contains(fn ($b) => is_numeric($b['pseudo_F'] ?? null) && $b['pseudo_F'] < 0))
            <p class="uji-catatan">
                Nilai pseudo-F negatif muncul karena jarak DTW bukan jarak Euclidean.
                Jumlah kuadrat dalam kelompok bisa melebihi jumlah kuadrat totalnya.
            </p>
        @endif

        @if ($lengkap && count($sb['baris']) > 1)
            <div class="gulir" style="margin-top: 0.9rem">
                <table class="tabel tabel-rapat">
                    <thead>
                    <tr><th>Jarak</th><th class="angka">pseudo-F</th><th class="angka">p PERMANOVA</th><th class="angka">F PERMDISP</th><th class="angka">p PERMDISP</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($sb['baris'] as $b)
                        <tr>
                            <th>{{ $b['jarak'] ?? Angka::KOSONG }}</th>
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
        <p class="uji-simpulan redup">Hasil uji belum tersedia untuk koridor ini.</p>
        <dl class="uji-metrik">
            <div class="uji-baris">
                <dt>PERMANOVA <small>pusat sebaran</small></dt>
                <dd class="uji-angka"><span>pseudo-F <span class="num">{{ Angka::KOSONG }}</span></span><span>p <span class="num">{{ Angka::KOSONG }}</span></span></dd>
                <dd><span class="tanda tanda-tidak">Belum diuji</span></dd>
            </div>
            <div class="uji-baris">
                <dt>PERMDISP <small>dispersi</small></dt>
                <dd class="uji-angka"><span>F <span class="num">{{ Angka::KOSONG }}</span></span><span>p <span class="num">{{ Angka::KOSONG }}</span></span></dd>
                <dd><span class="tanda tanda-tidak">Belum diuji</span></dd>
            </div>
        </dl>
        <p class="uji-catatan">
            {{ $sb['catatan'] ?? 'Sel PERMANOVA dan PERMDISP di notebook belum menghasilkan keluaran.' }}
            @if ($sb['n_permutasi'])
                Rancangan uji memakai <span class="num">{{ Angka::bulat($sb['n_permutasi']) }}</span> permutasi pada matriks jarak DTW.
            @endif
        </p>
    @endif
</article>
