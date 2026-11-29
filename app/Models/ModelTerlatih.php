<?php

namespace App\Models;

use App\Support\Angka;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Satu berkas model terlatih (.pt) hasil notebook: kumpulan model MSIFE per klaster
 * untuk satu koridor dan satu pendekatan embedding.
 */
#[Fillable(['nama', 'koridor', 'metode', 'berkas', 'nama_asli', 'ukuran', 'sha256',
    'jumlah_klaster', 'metadata', 'aktif', 'contoh', 'catatan', 'user_id'])]
class ModelTerlatih extends Model
{
    protected $table = 'model_terlatih';

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'aktif' => 'boolean',
            'contoh' => 'boolean',
            'ukuran' => 'integer',
            'jumlah_klaster' => 'integer',
        ];
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }

    public function scopeUntuk(Builder $query, string $koridor, ?string $metode = null): Builder
    {
        return $query->where('koridor', $koridor)
            ->when($metode, fn (Builder $q) => $q->where('metode', $metode));
    }

    /** Jadikan model ini pilihan bawaan untuk koridor dan metodenya. */
    public function aktifkan(): void
    {
        DB::transaction(function () {
            static::untuk($this->koridor, $this->metode)->whereKeyNot($this->getKey())->update(['aktif' => false]);
            $this->forceFill(['aktif' => true])->save();
        });
    }

    public function namaKoridor(): string
    {
        return config("msife.koridor.{$this->koridor}.nama", $this->koridor);
    }

    public function namaMetode(): string
    {
        return config("msife.metode.{$this->metode}.nama", $this->metode);
    }

    public function ukuranTerbaca(): string
    {
        return Angka::ukuranBerkas($this->ukuran);
    }

    public function berkasAda(): bool
    {
        return Storage::disk(config('msife.disk'))->exists($this->berkas);
    }

    /** Nilai yang sama untuk semua klaster (null bila berbeda antar-klaster). */
    public function seragam(string $kunci): mixed
    {
        return data_get($this->metadata, "seragam.{$kunci}");
    }

    /** Jumlah langkah yang diprediksi sekaligus (horizon dalam satuan interval). */
    public function nLangkah(): ?int
    {
        $n = data_get($this->metadata, 'n_langkah') ?? $this->seragam('n_langkah');

        return $n === null ? null : (int) $n;
    }

    public function horizonMenit(): ?float
    {
        $h = data_get($this->metadata, 'horizon_menit') ?? $this->seragam('horizon_menit');

        return $h === null ? null : (float) $h;
    }

    public function labelHorizon(): string
    {
        $h = $this->horizonMenit();

        return $h === null ? 'horizon tidak diketahui' : Angka::desimal($h, fmod($h, 1.0) == 0.0 ? 0 : 1).' menit';
    }
}
