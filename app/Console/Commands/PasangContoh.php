<?php

namespace App\Console\Commands;

use App\Exceptions\GalatLayanan;
use App\Models\ModelTerlatih;
use App\Models\Prediksi;
use App\Services\LayananInferensi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PasangContoh extends Command
{
    protected $signature = 'dashboard:contoh {--hapus : Hapus model, data, dan prediksi contoh}';

    protected $description = 'Pasang model dan data contoh SINTETIS untuk mencoba alur prediksi (bukan hasil penelitian)';

    public function handle(LayananInferensi $layanan): int
    {
        $disk = Storage::disk(config('msife.disk'));
        $folderModel = config('msife.folder.model');
        $folderContoh = config('msife.folder.contoh');

        if ($this->option('hapus')) {
            foreach (Prediksi::where('contoh', true)->get() as $prediksi) {
                $disk->delete($prediksi->berkas_hasil);
                $prediksi->delete();
            }
            foreach (ModelTerlatih::where('contoh', true)->get() as $model) {
                $disk->delete($model->berkas);
                $model->delete();
            }
            $disk->deleteDirectory($folderContoh);
            $this->info('Model, data, dan prediksi contoh dihapus.');

            return self::SUCCESS;
        }

        $sumber = database_path('contoh');
        $cadangan = json_decode((string) file_get_contents("{$sumber}/metadata.json"), true) ?: [];
        foreach (glob("{$sumber}/*.csv") as $csv) {
            $disk->put($folderContoh.'/'.basename($csv), (string) file_get_contents($csv));
        }

        $layananHidup = true;
        foreach (config('msife.koridor') as $koridor => $aturKoridor) {
            foreach (config('msife.metode') as $metode => $aturMetode) {
                $nama = "contoh_sintetis_{$koridor}_{$metode}.pt";
                if (! is_file("{$sumber}/{$nama}")) {
                    continue;
                }
                $path = "{$folderModel}/{$nama}";
                $disk->put($path, (string) file_get_contents("{$sumber}/{$nama}"));
                try {
                    $metadata = $layananHidup ? $layanan->periksaModel($path) : ($cadangan[$nama] ?? null);
                } catch (GalatLayanan) {
                    $layananHidup = false;
                    $metadata = $cadangan[$nama] ?? null;
                }
                $model = ModelTerlatih::updateOrCreate(['berkas' => $path], [
                    'nama' => "Contoh sintetis {$aturMetode['nama']} {$aturKoridor['nama']}",
                    'koridor' => $koridor,
                    'metode' => $metode,
                    'nama_asli' => $nama,
                    'ukuran' => $disk->size($path),
                    'sha256' => hash_file('sha256', "{$sumber}/{$nama}"),
                    'jumlah_klaster' => (int) ($metadata['jumlah_klaster'] ?? 0),
                    'metadata' => $metadata,
                    'contoh' => true,
                    'catatan' => 'Dilatih pada lintasan sintetis untuk uji alur. Bukan model penelitian.',
                ]);
                if (! ModelTerlatih::untuk($koridor, $metode)->aktif()->exists()) {
                    $model->aktifkan();
                }
                $this->line("  terpasang: {$model->nama} ({$model->jumlah_klaster} klaster)");
            }
        }

        $this->info('Contoh sintetis terpasang. Data masukan ada di pilihan "Berkas di server" pada halaman Prediksi baru.');
        if (! $layananHidup) {
            $this->warn('Layanan inferensi belum berjalan, jadi metadata diambil dari berkas bawaan. '
                .'Jalankan layanan Python sebelum membuat prediksi.');
        }

        return self::SUCCESS;
    }
}
