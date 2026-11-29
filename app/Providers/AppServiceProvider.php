<?php

namespace App\Providers;

use App\Services\HasilNotebook;
use App\Support\Angka;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HasilNotebook::class);
    }

    public function boot(): void
    {
        // Di server ber-HTTPS, semua tautan dan aset ikut https meski PHP berada di belakang proxy.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Paginator::defaultView('komponen.halaman');

        // Format angka gaya Indonesia: @angka(1234567) -> 1.234.567, @desimal(0.0982, 3) -> 0,098
        Blade::directive('angka', fn (string $e) => '<?php echo e(\\'.Angka::class."::bulat({$e})); ?>");
        Blade::directive('desimal', fn (string $e) => '<?php echo e(\\'.Angka::class."::desimal({$e})); ?>");
        Blade::directive('persen', fn (string $e) => '<?php echo e(\\'.Angka::class."::persen({$e})); ?>");
        Blade::directive('meter', fn (string $e) => '<?php echo e(\\'.Angka::class."::meter({$e})); ?>");

        // @aset('css/app.css') -> URL aset + ?v=<waktu ubah> agar browser mengambil versi terbaru.
        Blade::directive('aset', fn (string $e) => "<?php echo e(asset({$e}).'?v='.(@filemtime(public_path({$e})) ?: '1')); ?>");
    }
}
