<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class BuatAdmin extends Command
{
    protected $signature = 'dashboard:admin
        {--nama= : Nama pengelola}
        {--email= : Email untuk masuk}
        {--password= : Kata sandi (minimal 8 karakter); kosongkan agar ditanya}';

    protected $description = 'Buat atau perbarui akun pengelola dashboard';

    public function handle(): int
    {
        $nama = $this->option('nama') ?: text('Nama pengelola', default: 'Pengelola', required: true);
        $email = $this->option('email') ?: text('Email untuk masuk', required: true);
        $sandi = $this->option('password') ?: password('Kata sandi (minimal 8 karakter)', required: true);

        $validator = Validator::make(
            ['nama' => $nama, 'email' => $email, 'password' => $sandi],
            ['nama' => 'required|string|max:120', 'email' => 'required|email|max:190', 'password' => 'required|string|min:8'],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $pesan) {
                $this->error($pesan);
            }

            return self::FAILURE;
        }

        $akun = User::updateOrCreate(['email' => $email], ['name' => $nama, 'password' => $sandi]);
        $this->info(($akun->wasRecentlyCreated ? 'Akun dibuat: ' : 'Akun diperbarui: ').$email);

        return self::SUCCESS;
    }
}
