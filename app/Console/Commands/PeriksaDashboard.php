<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\LayananInferensi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PeriksaDashboard extends Command
{
    protected $signature = 'dashboard:periksa';

    protected $description = 'Periksa kesiapan dashboard: storage, basis data, akun pengelola, dan layanan inferensi';

    public function handle(LayananInferensi $layanan): int
    {
        $lolos = true;
        // $saran hanya ditampilkan bila pemeriksaan gagal; $keterangan bila lolos.
        $catat = function (string $nama, bool $baik, string $saran = '', string $keterangan = '') use (&$lolos) {
            $lolos = $lolos && $baik;
            $rincian = $baik ? $keterangan : $saran;
            $this->line(sprintf('  [%s] %s%s', $baik ? 'OK' : '!!', $nama, $rincian ? " - {$rincian}" : ''));
        };

        $catat('PHP '.PHP_VERSION, version_compare(PHP_VERSION, '8.3.0', '>='), 'butuh 8.3 atau lebih baru');
        $catat('APP_KEY terisi', filled(config('app.key')), 'jalankan php artisan key:generate');
        $catat('APP_DEBUG mati di production', ! (app()->isProduction() && config('app.debug')), 'set APP_DEBUG=false di .env');

        try {
            $disk = Storage::disk(config('msife.disk'));
            $disk->put(config('msife.folder.dashboard').'/.tulis', 'x');
            $disk->delete(config('msife.folder.dashboard').'/.tulis');
            $catat('Storage bisa ditulis', true, keterangan: $disk->path(''));
        } catch (Throwable $galat) {
            $catat('Storage bisa ditulis', false, $galat->getMessage());
        }

        try {
            $catat('Basis data dan migrasi', true, keterangan: User::count().' akun pengelola');
            if (User::count() === 0) {
                $this->warn('      Belum ada akun. Buat dengan: php artisan dashboard:admin');
            }
        } catch (Throwable $galat) {
            $catat('Basis data dan migrasi', false, 'jalankan php artisan migrate ('.class_basename($galat).')');
        }

        $sehat = $layanan->sehat();
        $catat('Layanan inferensi di '.$layanan->url(), $sehat['hidup'],
            (string) ($sehat['pesan'] ?? ''), 'PyTorch '.data_get($sehat, 'info.torch'));
        if ($sehat['hidup']) {
            $sama = $layanan->folderSama();
            $catat('Layanan membaca folder storage yang sama', $sama === true, $sama === false
                ? 'set MSIFE_DIR_DATA di python-service/.env ke '.Storage::disk(config('msife.disk'))->path('')
                : 'tidak bisa diperiksa; samakan MSIFE_LAYANAN_TOKEN dengan MSIFE_TOKEN');
            if (app()->isProduction() && ! data_get($sehat, 'info.token_aktif')) {
                $this->warn('      MSIFE_TOKEN belum diisi di layanan Python.');
            }
        }

        $this->line('  [..] Batas unggah PHP: upload_max_filesize='.ini_get('upload_max_filesize')
            .', post_max_size='.ini_get('post_max_size'));
        $this->newLine();
        $lolos ? $this->info('Semua pemeriksaan lolos.') : $this->error('Ada yang perlu diperbaiki (lihat tanda !!).');

        return $lolos ? self::SUCCESS : self::FAILURE;
    }
}
