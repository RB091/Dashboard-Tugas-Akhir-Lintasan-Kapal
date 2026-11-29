<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prediksi', function (Blueprint $table) {
            $table->id();
            $table->ulid('kode')->unique();              // dipakai di URL
            $table->string('judul');
            $table->string('koridor', 20)->index();
            $table->string('nama_masukan');
            $table->string('berkas_masukan')->nullable();
            $table->string('berkas_hasil');
            $table->json('model');                       // salinan: [{id, kunci, nama, berkas, contoh}]
            $table->json('opsi');
            $table->json('ringkas')->nullable();         // metrik agregat untuk daftar
            $table->unsignedInteger('jumlah_lintasan')->default(0);
            $table->unsignedInteger('jumlah_jendela')->default(0);
            $table->float('durasi_detik')->nullable();
            $table->boolean('contoh')->default(false);   // memakai model atau data sintetis
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prediksi');
    }
};
