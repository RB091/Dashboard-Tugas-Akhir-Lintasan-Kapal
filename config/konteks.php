<?php

/*
|--------------------------------------------------------------------------
| Konteks geografis dan regulasi kedua lokasi kajian
|--------------------------------------------------------------------------
|
| Diambil dari Tugas Akhir (bab latar belakang dan gambaran umum wilayah).
| Dipakai halaman Beranda (alasan pemilihan lokasi) dan Koridor (profil perairan).
| Tulis kalimat pendek tanpa tanda pisah, titik koma, garis tegak, atau titik tengah.
|
*/

return [

    'alasan' => [
        'judul' => 'Dua selat, dua aturan navigasi',
        'kalimat' => [
            'Kedua perairan dipilih untuk membandingkan pola lintasan dan prediktabilitas lalu lintas kapal.',
            'Selat Sunda sudah menerapkan skema pemisahan jalur formal atau Traffic Separation Scheme (TSS).',
            'Selat Madura adalah perairan terbuka tanpa skema pemisahan alur formal.',
        ],
        'sumber' => ['Kementerian Perhubungan RI (2020)'],
    ],

    'koridor' => [
        'sunda' => [
            'regulasi_singkat' => 'Jalur terpisah formal (TSS)',
            'sorotan' => [
                'angka' => '145',
                'satuan' => 'kapal per hari',
                'ket' => 'Sekitar 53.068 kapal per tahun melintasi selat ini.',
            ],
            // kartu Lokasi kajian di Beranda
            'kartu' => ['angka' => '145 kapal per hari', 'ket' => '53.068 kapal per tahun'],
            'ringkas' => [
                'Masuk Alur Laut Kepulauan Indonesia (ALKI) I.',
                'Lalu lintas internasional bertemu penyeberangan Merak dan Bakauheni.',
                'Kapal wajib mengikuti arah jalur TSS dan tidak memotong jalur.',
            ],
            'blok' => [
                'Geografi' => [
                    'Selat ini menghubungkan Pulau Jawa dan Sumatra, sekaligus Laut Jawa dengan Samudra Hindia.',
                    'Lebarnya di titik tersempit hanya sekitar 30 km.',
                    'Perairan ini termasuk ALKI I yang menghubungkan Laut China Selatan dengan Samudra Hindia melalui Selat Karimata.',
                    'Penetapan ALKI mengikuti ratifikasi UNCLOS 1982 melalui UU No. 17 Tahun 1985 dan PP No. 37 Tahun 2022.',
                ],
                'Lalu lintas' => [
                    'Sekitar 145 kapal melintas setiap hari, atau 53.068 kapal per tahun.',
                    'Lalu lintas internasional ALKI I bertemu dengan penyeberangan rutin Pelabuhan Merak dan Bakauheni.',
                    'Pertemuan kedua arus ini membuat risiko kecelakaan cukup tinggi.',
                ],
                'Regulasi' => [
                    'Pemerintah menetapkan Traffic Separation Scheme (TSS) di Selat Sunda.',
                    'Kapal wajib mengikuti arah jalur, menjauhi zona pemisah, dan tidak memotong jalur.',
                    'Skema ini mencakup inshore traffic zone, precautionary area, dan titik pelaporan kapal.',
                    'Pelaporan wajib bagi kapal berbendera Indonesia dan dianjurkan bagi kapal asing.',
                ],
            ],
            'sumber' => ['Kementerian Perhubungan RI (2020)', 'UU No. 17 Tahun 1985', 'PP No. 37 Tahun 2022'],
        ],

        'madura' => [
            'regulasi_singkat' => 'Perairan terbuka tanpa alur formal',
            'sorotan' => [
                'angka' => '26,1%',
                'satuan' => 'kenaikan rata-rata ukuran kapal',
                'ket' => 'Rata-rata ukuran kapal naik dari 4.843 GT menjadi 6.106 GT per kunjungan (2020-2024).',
            ],
            'kartu' => ['angka' => '26,1%', 'ket' => 'Kenaikan rata-rata ukuran kapal dari 4.843 GT menjadi 6.106 GT (2020-2024)'],
            'ringkas' => [
                'Daerah pelayaran terpadat kedua setelah Selat Malaka.',
                'Digerakkan oleh Pelabuhan Tanjung Perak.',
                'Perairan dangkal dan semi tertutup.',
            ],
            'blok' => [
                'Geografi' => [
                    'Selat Madura adalah perairan dangkal dan semi tertutup.',
                    'Selat ini memisahkan Pulau Jawa di sisi barat dan selatan dengan Pulau Madura di sisi utara.',
                    'Letaknya pada 6,5°-8,0° LS dan 112,5°-114,5° BT.',
                    'Bagian tengah selat berbentuk cekung sehingga arus yang masuk bergolak dan membentuk pusaran.',
                ],
                'Lalu lintas' => [
                    'Selat Madura adalah daerah pelayaran terpadat kedua setelah Selat Malaka.',
                    'Penggerak utamanya Pelabuhan Tanjung Perak, pelabuhan tersibuk setelah Tanjung Priok.',
                    'Kapal juga melayani Gresik, Kalianget, Tanjung Tembaga Probolinggo, Kalbut, Branta, Panarukan, Jangkar, Meimbo, dan Pasuruan.',
                ],
                'Regulasi' => [
                    'Selat Madura belum memiliki skema pemisahan alur formal seperti TSS.',
                    'Kapal berlayar di perairan terbuka tanpa jalur yang ditetapkan.',
                ],
            ],
            // Statistik kunjungan kapal BPS 2020-2024
            'tren' => [
                'judul' => 'Tren armada 2020-2024',
                'baris' => [
                    ['Kunjungan kapal', '27.443', '25.831'],
                    ['Total tonase', '132,92 juta GT', '157,73 juta GT'],
                    ['Rata-rata ukuran kapal', '4.843 GT', '6.106 GT'],
                ],
                'kalimat' => [
                    'Jumlah kunjungan sedikit turun, tetapi total tonase naik.',
                    'Rata-rata ukuran kapal naik 26,1% per kunjungan.',
                    'Ruang manuver di perairan dangkal ini pun makin terbatas.',
                ],
            ],
            'sumber' => ['Ashari dkk. (2024)', 'Setiyo Pranowo dkk. (2025)', 'Danil Arifin dkk. (2013)', 'BPS (2020-2024)', 'Kementerian Perhubungan RI (2020)'],
        ],
    ],
];
