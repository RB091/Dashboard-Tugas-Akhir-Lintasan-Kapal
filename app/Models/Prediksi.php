<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Satu kali inferensi: berkas data masukan + model yang dipakai + berkas hasil (JSON).
 */
#[Fillable(['judul', 'koridor', 'nama_masukan', 'berkas_masukan', 'berkas_hasil', 'model', 'opsi',
    'ringkas', 'jumlah_lintasan', 'jumlah_jendela', 'durasi_detik', 'contoh', 'user_id'])]
class Prediksi extends Model
{
    protected $table = 'prediksi';

    protected function casts(): array
    {
        return [
            'model' => 'array',
            'opsi' => 'array',
            'ringkas' => 'array',
            'contoh' => 'boolean',
            'durasi_detik' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Prediksi $prediksi) {
            $prediksi->kode ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'kode';
    }

    public function namaKoridor(): string
    {
        return config("msife.koridor.{$this->koridor}.nama", $this->koridor);
    }

    /** ADE (km) satu pelaku pada strata tertentu, atau null bila tidak dihitung. */
    public function ade(string $pelaku, string $strata = 'semua'): ?float
    {
        $nilai = data_get($this->ringkas, "metrik.{$strata}.{$pelaku}.ADE_km");

        return $nilai === null ? null : (float) $nilai;
    }
}
