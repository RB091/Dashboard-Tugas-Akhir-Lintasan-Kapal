<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use JsonException;

/**
 * Angka hasil notebook yang ditampilkan dashboard.
 *
 * Sumber bawaan : database/data/hasil_notebook.json (disalin dari keluaran sel notebook).
 * Sumber impor  : storage/app/private/dashboard/hasil_notebook.json, hasil sel ekspor di
 *                 notebook/ekspor_dashboard.py. Isinya boleh sebagian saja; bagian yang ada
 *                 menimpa bawaan, bagian lain tetap memakai bawaan.
 */
class HasilNotebook
{
    public const KUNCI_ATAS = ['meta', 'koridor', 'embedding', 'model', 'perbandingan', 'cpa',
        'lintasan_klaster', 'contoh_prediksi'];

    private const KUNCI_PER_KORIDOR = ['koridor', 'embedding', 'model', 'perbandingan', 'cpa',
        'lintasan_klaster', 'contoh_prediksi'];

    private ?array $data = null;

    public function semua(): array
    {
        if ($this->data === null) {
            $bawaan = $this->bacaBerkas(self::pathBawaan()) ?? [];
            $impor = $this->bacaImpor();
            $this->data = $impor ? self::gabung($bawaan, $impor) : $bawaan;
        }

        return $this->data;
    }

    public function ambil(string $kunci, mixed $bawaan = null): mixed
    {
        return data_get($this->semua(), $kunci, $bawaan);
    }

    /** @return array{jenis: string, diperbarui: ?Carbon, bagian: array<int, string>} */
    public function sumber(): array
    {
        $disk = $this->disk();
        if ($disk->exists(self::pathImpor())) {
            return [
                'jenis' => 'impor',
                'diperbarui' => Carbon::createFromTimestamp($disk->lastModified(self::pathImpor())),
                'bagian' => array_keys($this->bacaImpor() ?? []),
            ];
        }

        return ['jenis' => 'bawaan', 'diperbarui' => null, 'bagian' => []];
    }

    /** Simpan hasil ekspor notebook. Melempar InvalidArgumentException bila isinya tidak sah. */
    public function impor(string $json): void
    {
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $galat) {
            throw new InvalidArgumentException('Berkas bukan JSON yang sah: '.$galat->getMessage());
        }
        $masalah = self::periksa($data);
        if ($masalah) {
            throw new InvalidArgumentException(implode(' ', $masalah));
        }
        $this->disk()->put(self::pathImpor(), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->data = null;
    }

    public function kembalikanBawaan(): void
    {
        $this->disk()->delete(self::pathImpor());
        $this->data = null;
    }

    /** @return array<int, string> daftar masalah; kosong berarti sah */
    public static function periksa(mixed $data): array
    {
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            return ['Isi berkas harus berupa objek JSON dengan kunci seperti "model" atau "perbandingan".'];
        }
        $masalah = [];
        $asing = array_diff(array_keys($data), self::KUNCI_ATAS);
        if ($asing) {
            $masalah[] = 'Kunci tidak dikenal: '.implode(', ', $asing).'.';
        }
        $koridor = array_keys(config('msife.koridor'));
        $metode = array_keys(config('msife.metode'));
        foreach (self::KUNCI_PER_KORIDOR as $bagian) {
            if (! array_key_exists($bagian, $data)) {
                continue;
            }
            if (! is_array($data[$bagian]) || array_diff(array_keys($data[$bagian]), $koridor)) {
                $masalah[] = "Bagian \"{$bagian}\" harus berisi koridor ".implode(' atau ', $koridor).'.';

                continue;
            }
            if (in_array($bagian, ['embedding', 'model', 'cpa', 'lintasan_klaster'], true)) {
                foreach ($data[$bagian] as $k => $isi) {
                    if (! is_array($isi) || array_diff(array_keys($isi), $metode)) {
                        $masalah[] = "Bagian \"{$bagian}.{$k}\" harus berisi metode ".implode(' atau ', $metode).'.';
                    }
                }
            }
        }

        return $masalah;
    }

    /**
     * Gabung dua pohon data: objek digabung per kunci, sedangkan daftar (list) diganti utuh
     * supaya, misalnya, tabel 11 klaster tidak tercampur dengan sisa tabel 13 klaster.
     */
    public static function gabung(array $dasar, array $baru): array
    {
        foreach ($baru as $kunci => $nilai) {
            $lama = $dasar[$kunci] ?? null;
            $dasar[$kunci] = (is_array($nilai) && is_array($lama) && ! array_is_list($nilai) && ! array_is_list($lama))
                ? self::gabung($lama, $nilai)
                : $nilai;
        }

        return $dasar;
    }

    public static function pathBawaan(): string
    {
        return database_path('data/hasil_notebook.json');
    }

    public static function pathImpor(): string
    {
        return config('msife.folder.dashboard').'/hasil_notebook.json';
    }

    private function bacaImpor(): ?array
    {
        $disk = $this->disk();

        return $disk->exists(self::pathImpor()) ? $this->urai((string) $disk->get(self::pathImpor())) : null;
    }

    private function bacaBerkas(string $path): ?array
    {
        return is_file($path) ? $this->urai((string) file_get_contents($path)) : null;
    }

    private function urai(string $json): ?array
    {
        $data = json_decode($json, true);

        return is_array($data) ? $data : null;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('msife.disk'));
    }
}
