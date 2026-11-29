<?php

namespace App\Http\Controllers;

use App\Services\DataAis;
use App\Services\HasilNotebook;
use App\Support\StatistikKoridor;
use Illuminate\View\View;

class KoridorController extends Controller
{
    public function __invoke(HasilNotebook $hasil, DataAis $dataAis): View
    {
        $koridor = [];
        foreach (config('msife.koridor') as $kunci => $atur) {
            $k = (array) $hasil->ambil("koridor.{$kunci}", []);
            $koridor[$kunci] = array_merge($atur, $k, [
                'ringkas' => StatistikKoridor::ringkas($k),
                'navstatus_persen' => StatistikKoridor::proporsi($k, 'navstatus'),
                'navstatus_kelompok' => StatistikKoridor::kelompokNavstatus($k),
                'smi_persen' => StatistikKoridor::proporsi($k, 'smi'),
            ]);
        }

        $kunciGrafik = ['nama', 'warna', 'bbox', 'garis_potong', 'pelabuhan', 'label_darat', 'label_laut',
            'hilang_persen', 'kelas_kapal', 'kelas_titik', 'cog_komposisi_persen', 'rot_persen_tersedia', 'meteo_sog',
            'navstatus_persen', 'smi_persen'];

        return view('koridor.index', [
            'dataHalaman' => [
                'koridor' => collect($koridor)->map(fn ($k, $kunci) => collect($k)->only($kunciGrafik)->all() + [
                    // cuplikan lintasan per klaster (20 per klaster) sebagai gambaran kepadatan alur
                    'jejak' => collect((array) $hasil->ambil("lintasan_klaster.{$kunci}.mds_dtw", []))
                        ->map(fn ($l) => $l['jalur'] ?? [])->filter()->values()->all(),
                ])->all(),
                'nama_navstatus' => StatistikKoridor::NAMA_NAVSTATUS,
                'kelompok_navstatus' => StatistikKoridor::KELOMPOK_NAVSTATUS,
                'nama_smi' => StatistikKoridor::NAMA_SMI,
            ],
            'koridor' => $koridor,
            // tahap 1 uji statistik: PERMANOVA dan PERMDISP subset uji tiap koridor
            'ujiSebaran' => collect($koridor)
                ->map(fn ($k, $kunci) => collect((array) $hasil->ambil("perbandingan.{$kunci}", []))->only(['uji_permanova'])->all())
                ->all(),
            'meta' => $hasil->ambil('meta', []),
            // halaman pertama Data Explorer AIS dirender di server; halaman berikutnya lewat rute koridor.data-ais
            'dataAis' => $dataAis->tersedia() ? $dataAis->halaman(DataAis::filter([]), 1, DataAis::UKURAN_HALAMAN[0]) + ['meta' => $dataAis->meta()] : null,
            'lintasanKlaster' => $hasil->ambil('lintasan_klaster', []),
        ]);
    }
}
