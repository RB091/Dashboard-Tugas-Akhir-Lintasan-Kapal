<?php

/*
|--------------------------------------------------------------------------
| Pengaturan dashboard lintasan kapal
|--------------------------------------------------------------------------
|
| Semua nilai yang berbeda antara localhost dan server dibaca dari .env.
| Warna koridor dan metode sengaja disamakan dengan gambar di notebook.
|
*/

return [

    // API jembatan ke model PyTorch (folder python-service).
    'layanan' => [
        'url' => rtrim((string) env('MSIFE_LAYANAN_URL', 'http://127.0.0.1:8001'), '/'),
        'token' => env('MSIFE_LAYANAN_TOKEN'),
        'timeout' => (int) env('MSIFE_LAYANAN_TIMEOUT', 120),
        'timeout_sambung' => (int) env('MSIFE_LAYANAN_TIMEOUT_SAMBUNG', 3),
    ],

    // Disk tempat model, data masukan, dan hasil disimpan. Layanan Python harus
    // membaca folder yang sama (MSIFE_DIR_DATA = storage/app/private).
    'disk' => env('MSIFE_DISK', 'local'),

    'folder' => [
        'model' => 'model',
        'masukan' => 'masukan',
        'hasil' => 'hasil',
        'contoh' => 'contoh',
        'dashboard' => 'dashboard',
    ],

    'unggah' => [
        'ekstensi_model' => array_values(array_filter(array_map(
            'trim', explode(',', (string) env('MSIFE_EKSTENSI_MODEL', 'pt,pth'))
        ))),
        'maks_model_kb' => (int) env('MSIFE_MAKS_MODEL_KB', 204800),
        'ekstensi_data' => ['csv', 'txt', 'tsv', 'parquet'],
        'maks_data_kb' => (int) env('MSIFE_MAKS_DATA_KB', 51200),
    ],

    'koridor' => [
        'sunda' => ['nama' => 'Selat Sunda', 'warna' => '#1f4e79'],
        'madura' => ['nama' => 'Selat Madura', 'warna' => '#d9822b'],
    ],

    'metode' => [
        'mds_dtw' => [
            'nama' => 'MDS-DTW',
            'uraian' => 'Jarak DTW antarlintasan, lalu MDS klasik dua dimensi',
            'warna' => '#c0392b',
            'kolom_klaster' => 'cluster_mds',
        ],
        'fda_bfpca' => [
            'nama' => 'FDA-BFPCA',
            'uraian' => 'Pemulusan B-spline, lalu bivariate functional PCA',
            'warna' => '#1b7f6e',
            'kolom_klaster' => 'cluster_fda',
        ],
    ],

    // Horizon dan interval kini ditentukan berkas model (prediksi langsung, interval 1 menit).
    'prediksi' => [
        'langkah' => null,                  // null = jendela bergeser sejauh horizon, seperti evaluasi notebook
        'ambang_gerak_m_per_menit' => 50,   // penanda_gerak(): 50 m per menit x horizon
        'n_bootstrap' => 2000,
        'n_ulang_pengaruh' => 3,
        'maks_lintasan' => (int) env('MSIFE_MAKS_LINTASAN', 60),
        'maks_jendela_rinci' => (int) env('MSIFE_MAKS_JENDELA_RINCI', 1500),
    ],

    // HORIZON di notebook; pembanding utama kedua pendekatan adalah 10 menit.
    'horizon_menit' => [1, 3, 5, 10],
    'horizon_utama' => '10 menit',

];
