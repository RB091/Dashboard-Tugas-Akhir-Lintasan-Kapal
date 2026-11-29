<?php

namespace App\Services;

use App\Exceptions\GalatLayanan;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Klien HTTP untuk API jembatan FastAPI (python-service/app.py).
 *
 * Laravel tidak pernah mengirim isi berkas ke layanan: yang dikirim adalah path
 * relatif pada disk msife, lalu layanan membacanya dari folder yang sama.
 */
class LayananInferensi
{
    public function url(): string
    {
        return config('msife.layanan.url');
    }

    /** Status layanan untuk ditampilkan di halaman; tidak pernah melempar exception. */
    public function sehat(): array
    {
        try {
            $respons = $this->klien(timeout: 3)->get('/health');
        } catch (ConnectionException) {
            return ['hidup' => false, 'pesan' => $this->pesanTidakTersambung()];
        }
        if (! $respons->successful() || $respons->json('status') !== 'ok') {
            return ['hidup' => false, 'pesan' => "Layanan di {$this->url()} menjawab HTTP {$respons->status()}."];
        }

        return ['hidup' => true, 'pesan' => null, 'info' => $respons->json()];
    }

    /**
     * Apakah layanan membaca folder yang sama dengan disk Laravel?
     * Mengembalikan null bila layanan tidak bisa ditanya.
     */
    public function folderSama(): ?bool
    {
        $disk = Storage::disk(config('msife.disk'));
        $path = config('msife.folder.dashboard').'/.uji-'.Str::lower(Str::random(12));
        $disk->put($path, 'uji');
        try {
            return (bool) ($this->kirim('/berkas/ada', ['path' => $path], timeout: 5)['ada'] ?? false);
        } catch (GalatLayanan) {
            return null;
        } finally {
            $disk->delete($path);
        }
    }

    /** Periksa berkas model dan ambil metadatanya (jumlah klaster, konfigurasi, riwayat loss). */
    public function periksaModel(string $path): array
    {
        return $this->kirim('/model/periksa', ['path' => $path], timeout: 60);
    }

    /**
     * Jalankan inferensi.
     *
     * @param  array<int, array{kunci: string, label: string, path: string, kolom_klaster: ?string, klaster_tetap: ?int}>  $daftarModel
     */
    public function prediksi(array $daftarModel, string $pathData, array $opsi): array
    {
        return $this->kirim('/prediksi', [
            'daftar_model' => array_values($daftarModel),
            'data' => $pathData,
            'opsi' => $opsi,
        ], timeout: config('msife.layanan.timeout'));
    }

    private function kirim(string $jalur, array $badan, int $timeout): array
    {
        // Beri PHP waktu sedikit lebih lama daripada batas tunggu layanan, agar yang muncul
        // adalah pesan batas waktu yang jelas, bukan galat "Maximum execution time exceeded".
        if (function_exists('set_time_limit')) {
            @set_time_limit($timeout + 15);
        }

        try {
            $respons = $this->klien($timeout)->post($jalur, $badan);
        } catch (ConnectionException $galat) {
            $habisWaktu = str_contains(strtolower($galat->getMessage()), 'timed out');

            throw new GalatLayanan($habisWaktu
                ? "Layanan inferensi tidak menjawab dalam {$timeout} detik. Kurangi jumlah lintasan atau naikkan MSIFE_LAYANAN_TIMEOUT."
                : $this->pesanTidakTersambung());
        }
        if ($respons->successful() && is_array($respons->json())) {
            return $respons->json();
        }

        throw new GalatLayanan($this->pesanGalat($respons), $respons->status());
    }

    private function klien(int $timeout): PendingRequest
    {
        return Http::baseUrl($this->url())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(config('msife.layanan.timeout_sambung'))
            ->timeout($timeout)
            ->withHeaders(array_filter(['X-Token' => config('msife.layanan.token')]));
    }

    private function pesanTidakTersambung(): string
    {
        return "Layanan inferensi tidak bisa dihubungi di {$this->url()}. "
            .'Jalankan `uvicorn app:app --port 8001` di folder python-service, lalu coba lagi.';
    }

    private function pesanGalat(Response $respons): string
    {
        $rincian = $respons->json('detail');
        if (is_array($rincian)) {            // galat validasi FastAPI: daftar {loc, msg}
            $rincian = collect($rincian)->map(fn ($g) => is_array($g)
                ? trim(implode('.', array_slice((array) ($g['loc'] ?? []), 1)).': '.($g['msg'] ?? ''), ': ')
                : (string) $g)->implode('; ');
        }

        return match (true) {
            $respons->status() === 401 => 'Token layanan ditolak. Samakan MSIFE_LAYANAN_TOKEN (.env Laravel) dengan MSIFE_TOKEN (python-service/.env).',
            filled($rincian) => (string) $rincian,
            default => "Layanan inferensi menjawab HTTP {$respons->status()}.",
        };
    }
}
