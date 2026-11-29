<?php

use App\Http\Controllers\BerandaController;
use App\Http\Controllers\DataAisController;
use App\Http\Controllers\DataNotebookController;
use App\Http\Controllers\KoridorController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MasukController;
use App\Http\Controllers\ModelTerlatihController;
use App\Http\Controllers\PerbandinganController;
use App\Http\Controllers\PrediksiController;
use App\Http\Controllers\RisikoTabrakanController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Halaman yang bisa dibuka siapa saja (hanya membaca)
|--------------------------------------------------------------------------
*/
// Landing page penuh di "/", dashboard dimulai dari Ringkasan. Nama rute 'beranda' tetap
// menunjuk halaman Ringkasan agar semua tautan dashboard yang sudah ada tidak berubah.
Route::get('/', LandingController::class)->name('landing');
Route::get('/ringkasan', BerandaController::class)->name('beranda');
Route::get('/koridor', KoridorController::class)->name('koridor');
// Data Explorer AIS di panel Koridor: rekaman AIS per halaman (JSON), dibaca bertahap dari server.
Route::get('/koridor/data-ais', DataAisController::class)->middleware('throttle:120,1')->name('koridor.data-ais');
Route::get('/perbandingan/{koridor?}', PerbandinganController::class)->name('perbandingan');
Route::get('/prediksi', [PrediksiController::class, 'index'])->name('prediksi.index');
Route::get('/prediksi/contoh/{koridor}', [PrediksiController::class, 'contoh'])->name('prediksi.contoh');
// Panel analisis risiko tabrakan (DCPA dan TCPA) di dalam dashboard yang sama.
Route::get('/risiko-tabrakan', RisikoTabrakanController::class)->name('risiko');

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [MasukController::class, 'form'])->name('login');
    Route::post('/masuk', [MasukController::class, 'masuk'])->middleware('throttle:6,1')->name('masuk');
});

/*
|--------------------------------------------------------------------------
| Halaman pengelola: unggah model, jalankan prediksi, impor data notebook
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::post('/keluar', [MasukController::class, 'keluar'])->name('keluar');

    Route::get('/prediksi/baru', [PrediksiController::class, 'create'])->name('prediksi.create');
    Route::post('/prediksi', [PrediksiController::class, 'store'])->name('prediksi.store');
    Route::delete('/prediksi/{prediksi}', [PrediksiController::class, 'destroy'])->name('prediksi.destroy');

    Route::get('/model', [ModelTerlatihController::class, 'index'])->name('model.index');
    Route::post('/model', [ModelTerlatihController::class, 'store'])->name('model.store');
    Route::post('/model/daftarkan', [ModelTerlatihController::class, 'daftarkan'])->name('model.daftarkan');
    Route::get('/model/{model}', [ModelTerlatihController::class, 'show'])->name('model.show');
    Route::post('/model/{model}/aktifkan', [ModelTerlatihController::class, 'aktifkan'])->name('model.aktifkan');
    Route::delete('/model/{model}', [ModelTerlatihController::class, 'destroy'])->name('model.destroy');

    Route::get('/data', [DataNotebookController::class, 'index'])->name('data.index');
    Route::post('/data', [DataNotebookController::class, 'store'])->name('data.store');
    Route::delete('/data', [DataNotebookController::class, 'destroy'])->name('data.destroy');
    Route::get('/data/unduh', [DataNotebookController::class, 'unduh'])->name('data.unduh');
});

// Didefinisikan setelah /prediksi/baru supaya "baru" tidak dibaca sebagai kode prediksi.
Route::get('/prediksi/{prediksi}', [PrediksiController::class, 'show'])->name('prediksi.show');
Route::get('/prediksi/{prediksi}/data', [PrediksiController::class, 'data'])->name('prediksi.data');
