<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_terlatih', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('koridor', 20)->index();
            $table->string('metode', 20)->index();
            $table->string('berkas')->unique();          // path relatif pada disk msife
            $table->string('nama_asli');
            $table->unsignedBigInteger('ukuran');
            $table->string('sha256', 64)->index();
            $table->unsignedSmallInteger('jumlah_klaster')->default(0);
            $table->json('metadata')->nullable();        // hasil pemeriksaan layanan Python
            $table->boolean('aktif')->default(false);    // dipakai sebagai pilihan bawaan saat prediksi
            $table->boolean('contoh')->default(false);   // model sintetis bawaan project
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_terlatih');
    }
};
