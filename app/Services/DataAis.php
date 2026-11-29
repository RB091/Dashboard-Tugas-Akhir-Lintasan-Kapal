<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Data Explorer AIS: membaca data AIS terinterpolasi 1 menit dari berkas SQLite yang dibuat
 * notebook/ekspor_data_ais.py (salinan apa adanya dari parquet pemodelan notebook).
 *
 * Data dibaca per halaman di server, jadi browser tidak pernah memuat jutaan rekaman sekaligus.
 * Lintang dan bujur disimpan x 1e6, SOG dan COG x 10.
 */
class DataAis
{
    public const KORIDOR = ['sunda' => 1, 'madura' => 2];

    public const UKURAN_HALAMAN = [10, 50];

    /** Skema yang sama dengan notebook/ekspor_data_ais.py (dipakai pengujian). */
    public const SKEMA = [
        'CREATE TABLE meta (kunci TEXT PRIMARY KEY, nilai TEXT NOT NULL)',
        'CREATE TABLE lintasan (id INTEGER PRIMARY KEY, koridor INTEGER NOT NULL, kode TEXT NOT NULL, mmsi INTEGER NOT NULL, waktu_mulai INTEGER NOT NULL, waktu_selesai INTEGER NOT NULL, n_titik INTEGER NOT NULL)',
        'CREATE INDEX lintasan_kode ON lintasan (kode)',
        'CREATE TABLE titik (koridor INTEGER NOT NULL, waktu INTEGER NOT NULL, lintasan_id INTEGER NOT NULL, lat INTEGER, lon INTEGER, sog INTEGER, cog INTEGER, PRIMARY KEY (koridor, waktu, lintasan_id)) WITHOUT ROWID',
        'CREATE INDEX titik_lintasan ON titik (lintasan_id, waktu)',
    ];

    public function tersedia(): bool
    {
        $path = (string) config('database.connections.ais.database');

        return $path !== '' && is_file($path);
    }

    /** Ringkasan bawaan per koridor dari tabel meta (n_titik, n_kapal, n_lintasan, rentang waktu). */
    public function meta(): array
    {
        if (! $this->tersedia()) {
            return [];
        }

        return Cache::remember('data-ais:meta:'.$this->versi(), now()->addDay(), fn () => DB::connection('ais')->table('meta')
            ->pluck('nilai', 'kunci')->map(fn ($v) => json_decode($v, true))->all());
    }

    /**
     * Normalisasi filter dari permintaan: koridor, q (MMSI atau ID lintasan), mulai, selesai (Y-m-d).
     *
     * @return array{koridor: string, q: string, mulai: ?string, selesai: ?string}
     */
    public static function filter(array $masukan): array
    {
        $koridor = in_array($masukan['koridor'] ?? '', array_keys(self::KORIDOR), true) ? $masukan['koridor'] : 'semua';
        // MMSI dan ID lintasan hanya berisi angka dan garis bawah; karakter lain dibuang (aman untuk GLOB)
        $q = substr(preg_replace('/[^0-9_]/', '', (string) ($masukan['q'] ?? '')), 0, 20);
        $tanggal = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return ['koridor' => $koridor, 'q' => strlen($q) >= 3 ? $q : '', 'mulai' => $tanggal($masukan['mulai'] ?? null),
            'selesai' => $tanggal($masukan['selesai'] ?? null)];
    }

    /**
     * Satu halaman rekaman beserta jumlah rekaman, kapal unik, dan lintasan untuk filter yang sama.
     */
    public function halaman(array $filter, int $halaman = 1, int $per = 10): array
    {
        $per = in_array($per, self::UKURAN_HALAMAN, true) ? $per : self::UKURAN_HALAMAN[0];
        $jumlah = $this->jumlah($filter);
        $halamanTotal = max(1, (int) ceil($jumlah['rekaman'] / $per));
        $halaman = min(max(1, $halaman), $halamanTotal);

        // ambil kunci halaman dulu tanpa join (lompatan offset jutaan baris tetap cepat di kunci primer),
        // baru lengkapi MMSI dan ID lintasan untuk baris yang tampil saja
        $titik = $jumlah['rekaman'] === 0 ? collect() : $this->kueriTitik($filter)
            ->orderBy('t.koridor')->orderBy('t.waktu')->orderBy('t.lintasan_id')
            ->offset(($halaman - 1) * $per)->limit($per)
            ->get(['t.koridor', 't.waktu', 't.lintasan_id', 't.lat', 't.lon', 't.sog', 't.cog']);
        $lintasan = $titik->isEmpty() ? collect() : DB::connection('ais')->table('lintasan')
            ->whereIn('id', $titik->pluck('lintasan_id')->unique()->values())->get(['id', 'kode', 'mmsi'])->keyBy('id');
        $baris = $titik
            ->map(fn ($r) => [
                'koridor' => array_search((int) $r->koridor, self::KORIDOR, true),
                'waktu' => Carbon::createFromTimestampUTC($r->waktu)->format('Y-m-d H:i:s'),
                'mmsi' => (int) $lintasan[$r->lintasan_id]->mmsi,
                'lintasan' => $lintasan[$r->lintasan_id]->kode,
                'lat' => $r->lat === null ? null : $r->lat / 1e6,
                'lon' => $r->lon === null ? null : $r->lon / 1e6,
                'sog' => $r->sog === null ? null : $r->sog / 10,
                'cog' => $r->cog === null ? null : $r->cog / 10,
            ])->all();

        return $jumlah + ['baris' => $baris, 'halaman' => $halaman, 'per' => $per, 'halaman_total' => $halamanTotal,
            'koridor' => $filter['koridor'] === 'semua' ? count(self::KORIDOR) : 1, 'filter' => $filter];
    }

    /** Jumlah rekaman, kapal unik (MMSI), dan lintasan untuk filter; tanpa filter memakai meta. */
    public function jumlah(array $filter): array
    {
        $meta = $this->meta();
        if ($filter['q'] === '' && ! $filter['mulai'] && ! $filter['selesai'] && isset($meta[$filter['koridor']])) {
            $m = $meta[$filter['koridor']];

            return ['rekaman' => (int) $m['n_titik'], 'kapal' => (int) $m['n_kapal'], 'lintasan' => (int) $m['n_lintasan']];
        }

        return Cache::remember('data-ais:jumlah:'.$this->versi().':'.md5(json_encode($filter)), now()->addDay(), function () use ($filter) {
            $lintasan = $this->kueriLintasan($filter);
            // tanpa filter tanggal, jumlah rekaman pencarian = jumlah titik lintasan yang cocok (tepat, tanpa memindai titik)
            $tanpaTanggal = ! $filter['mulai'] && ! $filter['selesai'];

            return [
                'rekaman' => (int) ($tanpaTanggal ? (clone $lintasan)->sum('n_titik') : $this->kueriTitik($filter)->count()),
                'kapal' => (int) (clone $lintasan)->distinct()->count('mmsi'),
                'lintasan' => (int) (clone $lintasan)->count(),
            ];
        });
    }

    private function kueriTitik(array $filter): Builder
    {
        $q = DB::connection('ais')->table('titik as t');
        $kode = $filter['koridor'] === 'semua' ? array_values(self::KORIDOR) : [self::KORIDOR[$filter['koridor']]];
        $q->whereIn('t.koridor', $kode);
        [$awal, $akhir] = $this->rentang($filter);
        if ($awal !== null) {
            $q->where('t.waktu', '>=', $awal);
        }
        if ($akhir !== null) {
            $q->where('t.waktu', '<=', $akhir);
        }
        if ($filter['q'] !== '') {
            // awalan pendek (misalnya 525) cocok dengan ribuan lintasan: telusuri kunci primer (+ mematikan indeks
            // lintasan_id) supaya halaman berhenti cepat; awalan panjang memakai indeks lintasan_id
            $banyak = DB::connection('ais')->table('lintasan')->whereRaw('kode GLOB ?', [$filter['q'].'*'])->count() > 200;
            $q->whereRaw(($banyak ? '+' : '').'t.lintasan_id IN (SELECT id FROM lintasan WHERE kode GLOB ?)', [$filter['q'].'*']);
        }

        return $q;
    }

    /** Lintasan yang punya rekaman dalam filter (lintasan 1 menit bersambung, jadi cukup cek irisan rentang waktu). */
    private function kueriLintasan(array $filter): Builder
    {
        $q = DB::connection('ais')->table('lintasan');
        if ($filter['koridor'] !== 'semua') {
            $q->where('koridor', self::KORIDOR[$filter['koridor']]);
        }
        if ($filter['q'] !== '') {
            $q->whereRaw('kode GLOB ?', [$filter['q'].'*']);
        }
        [$awal, $akhir] = $this->rentang($filter);
        if ($awal !== null) {
            $q->where('waktu_selesai', '>=', $awal);
        }
        if ($akhir !== null) {
            $q->where('waktu_mulai', '<=', $akhir);
        }

        return $q;
    }

    /** @return array{0: ?int, 1: ?int} detik UTC awal hari mulai dan akhir hari selesai */
    private function rentang(array $filter): array
    {
        return [
            $filter['mulai'] ? Carbon::parse($filter['mulai'].' 00:00:00', 'UTC')->getTimestamp() : null,
            $filter['selesai'] ? Carbon::parse($filter['selesai'].' 23:59:59', 'UTC')->getTimestamp() : null,
        ];
    }

    /** Cache ikut berganti bila berkas SQLite dibuat ulang. */
    private function versi(): string
    {
        $path = (string) config('database.connections.ais.database');

        return is_file($path) ? (string) filemtime($path) : '0';
    }
}
