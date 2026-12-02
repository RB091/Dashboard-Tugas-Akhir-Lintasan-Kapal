# Dashboard Lintasan Kapal

Dashboard web untuk penelitian prediksi lintasan kapal di Selat Sunda dan Selat Madura menggunakan kerangka kerja IDCMSA-MSIFE yang dikembangkan oleh Li et al. (2026) dengan doi sebagai berikut https://doi.org/10.1016/j.ocecoaman.2026.108160. Dalam penelitian ini, bagian trajectory embedding dengan Multidimensional Scaling - Dynamic Time Warping dalam kerangka kerja tersebut dibandingkan dengan jika trajectory embedding digantikan dengan Functional Data Analysis - Bivariate Principal Component Analysis. Isi pada Dashboard terdiri dari:

1. **Beranda** (`/`): Berisi peta geografis dua koridor perairan yang menjadi lokasi observasi. Selain itu, tersaji juga laporan seperti jumlah titik laporan Automatic Identification System, jumlah kapal yang terekam di Selat Sunda, jumlah kapal yang terekam di Selat Madura, jumlah lintasan kapal di masing-masing koridor perairan, dan horizon yang digunakan dalam prediksi. Selanjutnya, terdapat juga karakteristik masing-masing koridor perairan dengan aturan navigasi yang berbeda pula. Terdapat 5 alur penelitian yang dilakukan, dimulai dari pemeriksaan data, interpolasi, clustering, pemodelan, dan evaluasi.
2. **Ringkasan** (`/ringkasan`): Key Performance Indicator uji berpasangan 10 menit per koridor ditampilkan dengan isi dimulai dari seluruh metrik evaluasi Average Displacement Error, Final Displacement Error, dan Maximum Displacement Error pada setiap model yang dihasilkan. Statistik uji seperti Permutation Analysis of Variance (PERMANOVA), Permutation Analysis Dispersion, dan Diebold Mariano juga disajikan pada panel ini. 
3. **Koridor**: penjelajah bertab (peta dan kepadatan, kualitas data dan pola missing, kelas AIS dan MMSI ganda, Navstatus dan SMI).
4. **Perbandingan metode**: Berisi perbandingan dua pendekatan trajectory embedding Multidimensional Scaling-Dynamic Time Warping dan Functional Data Analysis-Bivariate Functional Principal Component Analysis, mulai dari embedding dan cluster, pemilihan konfigurasi dan stride, hasil uji tiap horizon (1, 3, 5, 10 menit) dengan CI bootstrap, kondisi haluan, uji berpasangan, sampai penerapan indeks risiko tabrakan Distance Closest to Point of Approach/Time Closest to Point of Approach.
5. **Prediksi**: Kanvas peta lintasan uji aktual dengan prediksi kedua pendekatan untuk horizon 1, 3, 5, 10 menit disajikan serta disimulasikan menggunakan beberapa horizon (1 menit, 3 menit, 5 menit, dan 10 menit), ditambah riwayat prediksi dari model terlatih (`.pt`) yang diunggah lalu dipakai memprediksi data AIS baru, **tanpa pelatihan ulang**.
6. **Risiko Tabrakan**: Simulasi beberapa skenario perhitungan Closest to Point of Approach/Time Closest to Point of Approach di tiap koridor dengan rentang waktu dari 0 menit sampai 10 menit ke depan.

Navigasi utama ada di bilah atas; menu **Pengelola** (kanan atas) berisi Model terlatih, Data notebook, Prediksi baru,
dan Keluar. Contoh kanvas Prediksi dibaca dari bagian `contoh_prediksi` di `hasil_notebook.json` lewat
`GET /prediksi/contoh/{koridor}`. Distribusi Navstatus dan SMI (bagian `koridor.*.navstatus|smi`) dihitung dengan kode sel
"Status Navigasi" dan "Special Manouvre Indicator" notebook; sel ekspor mengisinya bila `df_sunda` dan `df_madura` ada di sesi.

Angka di tiga halaman pertama berasal dari `IDCMSA_MSIFE.ipynb` versi interval 1 menit dan disimpan di
`database/data/hasil_notebook.json`. Halaman Prediksi menghitung langsung dari model dan data yang diunggah.

Model MSIFE kini memprediksi **seluruh horizon sekaligus** (lapisan FC mengeluarkan 2 x n_langkah, posisi =
posisi terakhir + delta.cumsum), dari data berinterval 60 detik. Satu berkas `.pt` = satu horizon; dua pendekatan
hanya bisa dibandingkan bila horizonnya sama (pembanding utama: 10 menit).

## Alur Kerja Website Dashboard

<img width="944" height="682" alt="image" src="https://github.com/user-attachments/assets/2660eff7-8ea9-4680-a9ee-4a284bf1ea47" />

Laravel mengurus halaman, akun pengelola, unggahan, dan riwayat prediksi. Model PyTorch dijalankan oleh layanan
kecil di `python-service/`. Laravel tidak mengirim isi berkas ke layanan itu, hanya **path relatif**; kedua proses
membaca folder `storage/app/private` yang sama. Tanpa layanan Python, halaman Ringkasan, Koridor, dan
Perbandingan tetap berjalan; hanya unggah model dan prediksi baru yang membutuhkannya.

## Struktur folder

```
app/
  Console/Commands/        dashboard:admin, dashboard:contoh, dashboard:periksa
  Http/Controllers/        Beranda, Koridor, Perbandingan, Prediksi, ModelTerlatih, DataNotebook, Masuk
  Http/Requests/           validasi unggah model dan formulir prediksi
  Http/Middleware/         HeaderKeamanan (CSP dan header lain)
  Models/                  ModelTerlatih, Prediksi, User
  Services/                LayananInferensi (klien API Python), HasilNotebook (pembaca data notebook)
  Support/Angka.php        format angka dan koordinat gaya Indonesia
config/msife.php           semua pengaturan dashboard (URL layanan, batas unggah, warna)
database/
  data/hasil_notebook.json angka dari keluaran notebook
  contoh/                  model dan data SINTETIS untuk mencoba alur
  migrations/              tabel model_terlatih dan prediksi
resources/views/           tampilan Blade (tata-letak, komponen, satu folder per halaman)
public/
  css/app.css, js/         gaya dan skrip halaman (tanpa proses build)
  vendor/                  Chart.js dan Leaflet, disertakan agar tidak bergantung pada CDN
  geo/                     garis pantai Natural Earth untuk peta dasar luring
routes/web.php             semua rute
python-service/
  app.py                   API jembatan FastAPI
  msife/                   arsitektur, pemuat model, pra-proses, inferensi (mengikuti kode notebook)
  tests/                   uji layanan
notebook/ekspor_dashboard.py   sel untuk mengekspor hasil terbaru dari notebook
deploy/                    Nginx, systemd, batas unggah PHP, skrip pembaruan
tests/                     uji Laravel
```

## Kebutuhan

| Komponen | Versi | Catatan |
| --- | --- | --- |
| PHP | 8.3 atau lebih baru | ekstensi: `pdo_sqlite`, `mbstring`, `openssl`, `curl`, `fileinfo`, `xml`, `zip` |
| Composer | 2.x | |
| Python | 3.10 atau lebih baru | untuk layanan inferensi |
| PyTorch | 2.5 atau lebih baru, versi CPU | GPU tidak diperlukan |

Node.js tidak diperlukan. Basis data bawaan adalah SQLite, cukup untuk dashboard ini.

---

## A. Menjalankan di localhost

Buka dua terminal di folder project.

### 1. Siapkan Laravel (terminal pertama)

```bash
composer install
cp .env.example .env              # Windows: copy .env.example .env
php artisan key:generate
php artisan migrate               # jawab "yes" bila ditanya membuat database.sqlite
php artisan dashboard:admin       # membuat akun pengelola (nama, email, kata sandi)
```

### 2. Siapkan layanan Python (terminal kedua)

```bash
cd python-service
python -m venv .venv
source .venv/bin/activate         # Windows: .venv\Scripts\activate
pip install torch --index-url https://download.pytorch.org/whl/cpu
pip install -r requirements.txt
uvicorn app:app --port 8001
```

Biarkan terminal ini terbuka. Layanan siap bila muncul `Uvicorn running on http://127.0.0.1:8001`.

### 3. Jalankan dashboard (terminal pertama)

```bash
php artisan serve
```

Buka <http://localhost:8000>. Halaman Ringkasan, Koridor, dan Perbandingan langsung berisi angka notebook.

### 4. Coba alur prediksi dengan contoh sintetis (opsional)

```bash
php artisan dashboard:contoh
```

Perintah ini memasang empat model kecil (horizon 10 menit, interval 1 menit) yang dilatih dengan kode
`coba()` notebook pada lintasan **sintetis**, beserta data contohnya. Bila sebelumnya contoh lama (10 detik)
pernah dipasang, jalankan dulu `php artisan dashboard:contoh --hapus`, karena model format lama kini ditolak.
Masuk lewat "Masuk sebagai pengelola", buka **Prediksi > Prediksi baru**, pilih "Berkas di server", lalu jalankan.
Semua yang berasal dari contoh diberi tanda "contoh sintetis" dan bukan hasil penelitian. Hapus dengan
`php artisan dashboard:contoh --hapus`.

### 5. Periksa pemasangan

```bash
php artisan dashboard:periksa
```

Perintah ini memeriksa storage, basis data, akun, layanan Python, dan apakah layanan membaca folder yang sama.

---

## B. Memakai model dan data penelitian

### Model terlatih

Notebook menyimpan model dengan `simpan_hasil()`, yaitu `torch.save(mk, f"{folder}/{awalan}_{nama}.pt")`,
dengan `mk[c] = {"state_dict", "mi", "ma", "konfig", "n_langkah", "n_fitur", "panjang", "epoch", ...}`.
Unggah berkas horizon yang ingin dipakai, misalnya `sunda_msife_10_menit.pt` dari `model IDCMSA/Sunda` dan
`model FDA/Sunda`, lewat halaman **Model terlatih**. Horizon dibaca dari `n_langkah` di dalam berkas; interval
tidak ikut disimpan notebook, jadi diambil dari `MSIFE_INTERVAL_S` di `python-service/.env` (bawaan 60).
Model format lama (prediksi rekursif satu langkah, interval 10 detik) ditolak dengan pesan yang jelas.

Ada dua cara memasukkan model:

1. **Unggah** lewat formulir. Batas bawaan PHP hanya 2 MB per berkas; naikkan `upload_max_filesize` dan
   `post_max_size` di `php.ini` (lihat `deploy/php-unggah.ini`).
2. **Daftarkan dari storage**: salin berkas ke `storage/app/private/model/`, lalu klik "Daftarkan berkas ini"
   di halaman yang sama. Cara ini tidak terkena batas unggah.

Format yang diterima adalah `.pt`/`.pth`, karena itulah yang dihasilkan notebook. `.h5` adalah format Keras dan
tidak bisa memuat model PyTorch ini. `.pkl`/`.joblib` adalah pickle bebas yang bisa menjalankan kode saat dibuka,
jadi ditolak secara bawaan (lihat bagian Keamanan).

### Data untuk prediksi

CSV dengan kolom berikut (nama kolom mengikuti notebook):

| Kolom | Wajib | Keterangan |
| --- | --- | --- |
| `TimeStamp`, `Longitude`, `Latitude` | ya | `created_at`, `lat`, `lon` juga dikenali |
| `trajectory_id` | tidak | tanpa kolom ini `mmsi` dipakai; tanpa keduanya semua baris dianggap satu lintasan |
| `SOG`, `COG` | tidak | bila kosong, diturunkan dari perpindahan posisi |
| 13 kolom meteo | tidak | bila tidak ada, diisi nilai tengah rentang data latih dan diberi peringatan |
| `cluster_mds`, `cluster_fda` | tidak | klaster lintasan menurut tiap pendekatan |

Data yang jarak waktunya belum 60 detik diinterpolasi dengan Hermite kubik, port langsung dari
`interpolate_segment()` di notebook. Prediksi tidak memakai meteo masa depan. Jendela bawaan bergeser sejauh
horizon (tidak tumpang tindih) dan kapal disebut bergerak bila berpindah minimal 50 m per menit horizon,
sama dengan `penanda_gerak()`. Opsi "pengaruh grup fitur" menjalankan port `importance_permutasi()`. Bila kolom klaster tidak ada, klaster dipilih dari galat hindcast terkecil;
ini kemudahan dashboard, bukan bagian metode, dan galat untuk lintasan seperti itu cenderung optimistis.

### Memperbarui angka dari notebook

Bagian model, perbandingan, dan CPA di data bawaan dihitung oleh sel ekspor dalam satu sesi, dari model
`.pt` hasil `simpan_hasil()` dan data parquet 60 detik: evaluasi semua horizon, `ci_bootstrap()`,
`kategori_haluan()`, uji berpasangan, uji KS, dan CPA (termasuk pada lintasan uji bersama). Untuk memperbarui
angka setelah notebook dijalankan ulang:

1. Jalankan sel definisi fungsi notebook (Konfigurasi sampai Analisis Lanjutan, fungsi Perbandingan, fungsi CPA),
   lalu salin isi `notebook/ekspor_dashboard.py` ke sel baru dan jalankan. Sesuaikan `SUMBER`, `DIR_MODELLING`,
   dan `FOLDER_EKSPOR` di awal sel bila lokasi berkas berbeda.
2. Unggah `hasil_notebook.json` yang dihasilkan di halaman **Data notebook**.
3. `lintasan_uji_sunda.csv` dan `lintasan_uji_madura.csv` dari folder yang sama berisi lintasan uji bersama
   lengkap dengan kolom klaster; pakai sebagai data di halaman **Prediksi baru**.

Bagian embedding (waktu DTW, tabel batas anggota minimum, variansi FPC) dan karakteristik koridor tetap
disalin dari keluaran sel notebook, karena sel ekspor tidak menghitung ulang pengelompokan.

---

## C. Deploy ke server

Panduan ini untuk VPS Ubuntu 24.04 dengan Nginx dan PHP-FPM 8.3. Layanan Python membutuhkan proses yang
berjalan terus dan sekitar 500 MB RAM untuk PyTorch, jadi shared hosting biasa tidak cukup. VPS dengan RAM
2 GB sudah memadai. Contoh di bawah memakai folder `/var/www/dashboard-lintasan` dan domain `contoh.domain.id`.

### 1. Pasang paket

```bash
sudo apt update
sudo apt install -y nginx php8.3-fpm php8.3-cli php8.3-mbstring php8.3-xml php8.3-curl \
    php8.3-sqlite3 php8.3-zip php8.3-bcmath python3-venv unzip git
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### 2. Salin kode

```bash
sudo mkdir -p /var/www/dashboard-lintasan
sudo chown $USER:www-data /var/www/dashboard-lintasan
# unggah isi project ke folder itu (scp, rsync, atau git clone), lalu:
cd /var/www/dashboard-lintasan
composer install --no-dev --optimize-autoloader
```

### 3. Atur `.env` Laravel

```bash
cp .env.example .env
php artisan key:generate
openssl rand -hex 32          # salin hasilnya sebagai token layanan
nano .env
```

Ubah baris berikut:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://contoh.domain.id
MSIFE_LAYANAN_TOKEN=<token acak tadi>
```

### 4. Basis data, akun, dan izin folder

```bash
php artisan migrate --force
php artisan dashboard:admin
sudo chown -R $USER:www-data .
sudo chmod -R ug+rwX storage bootstrap/cache database
sudo find storage bootstrap/cache database -type d -exec chmod g+s {} \;
```

### 5. Layanan Python sebagai layanan systemd

```bash
cd python-service
python3 -m venv .venv
.venv/bin/pip install torch --index-url https://download.pytorch.org/whl/cpu
.venv/bin/pip install -r requirements.txt
cp .env.example .env
nano .env                      # isi MSIFE_TOKEN dengan token yang sama
chmod 640 .env && sudo chgrp www-data .env
cd ..
sudo cp deploy/msife-inferensi.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now msife-inferensi
```

Layanan hanya mendengarkan di `127.0.0.1:8001`, jadi tidak terbuka ke internet. Jangan membuka port 8001
di firewall.

### 6. PHP dan Nginx

```bash
sudo cp deploy/php-unggah.ini /etc/php/8.3/fpm/conf.d/99-dashboard.ini
sudo systemctl restart php8.3-fpm
sudo cp deploy/nginx.conf /etc/nginx/sites-available/dashboard-lintasan
sudo nano /etc/nginx/sites-available/dashboard-lintasan     # ganti server_name dan root bila perlu
sudo ln -s /etc/nginx/sites-available/dashboard-lintasan /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

### 7. HTTPS

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d contoh.domain.id
```

### 8. Optimalkan dan periksa

```bash
php artisan optimize
php artisan dashboard:periksa
```

Semua baris harus bertanda `OK`. Setelah itu masuk sebagai pengelola dan unggah model.

### Memperbarui dashboard di server

Salin kode baru ke folder project, lalu jalankan `bash deploy/perbarui.sh`. Model, data unggahan, dan riwayat
prediksi di `storage/` dan `database/database.sqlite` tidak tersentuh. Cadangkan dua lokasi itu secara berkala.

---

## Keamanan

- Halaman pengelola (model, prediksi baru, data notebook) butuh login. Akun hanya dibuat dari terminal server.
- Berkas `.pt` adalah pickle. Layanan membukanya dengan `torch.load(weights_only=True)` dan daftar izin sempit
  (tensor, angka, dict, list, array numpy), jadi berkas yang disusupi kode ditolak tanpa dijalankan.
  `MSIFE_IZINKAN_PICKLE=1` mematikan perlindungan ini; pakai hanya untuk berkas buatan sendiri.
- Layanan Python menolak path di luar folder data dan, bila `MSIFE_TOKEN` diisi, menolak permintaan tanpa token.
- Saat `APP_DEBUG=false`, semua halaman memakai Content-Security-Policy tanpa skrip inline.
- Peta dasar bawaan digambar dari berkas lokal. Lapisan Esri Ocean dan OpenStreetMap baru dimuat bila dipilih
  di kendali lapisan peta; pemakaiannya tunduk pada ketentuan masing-masing penyedia.

## API jembatan (python-service)

| Endpoint | Fungsi |
| --- | --- |
| `GET /health` | status layanan, versi PyTorch |
| `POST /berkas/ada` | apakah sebuah path terlihat dari layanan |
| `POST /model/periksa` | memeriksa berkas model, mengembalikan klaster, konfigurasi, riwayat loss |
| `POST /prediksi` | menjalankan inferensi untuk satu berkas data |

Contoh panggilan langsung:

```bash
curl -s http://127.0.0.1:8001/prediksi -H "Content-Type: application/json" -H "X-Token: $TOKEN" -d '{
  "daftar_model": [{"kunci": "fda_bfpca", "label": "FDA-BFPCA", "path": "model/berkas.pt", "kolom_klaster": "cluster_fda"}],
  "data": "masukan/lintasan.csv",
  "opsi": {"langkah": null, "ambang_gerak_m_per_menit": 50, "analisis_pengaruh": false}
}'
```

Dokumentasi interaktif tersedia di <http://127.0.0.1:8001/docs> selama layanan berjalan.

## Pengujian

```bash
php artisan test                          # uji Laravel, layanan Python dipalsukan
cd python-service && pip install -r requirements-dev.txt && pytest -q    # uji layanan
```

Uji layanan Python membandingkan keluaran dengan nilai acuan yang dihitung saat berkas contoh dibuat, jadi
sekaligus memastikan pemasangan PyTorch di mesin Anda memberi angka yang sama. Uji ini juga memastikan model
format lama dan dua model ber-horizon beda ditolak.

## Pemecahan masalah

| Gejala | Penyebab dan jalan keluar |
| --- | --- |
| "Layanan inferensi tidak bisa dihubungi" | Layanan Python belum berjalan, atau `MSIFE_LAYANAN_URL` salah. |
| "Token layanan ditolak" | `MSIFE_LAYANAN_TOKEN` (Laravel) berbeda dengan `MSIFE_TOKEN` (python-service). |
| "Berkas model tidak ditemukan" padahal sudah diunggah | Layanan membaca folder lain. Isi `MSIFE_DIR_DATA` dengan path `storage/app/private`. |
| Unggahan gagal tanpa pesan jelas | Berkas melebihi `upload_max_filesize`/`post_max_size`, atau `client_max_body_size` Nginx. |
| "Berkas memuat objek di luar daftar aman" | Berkas bukan hasil `torch.save` seperti di notebook. |
| "Ini model format lama" | Berkas dari notebook 10 detik. Unggah hasil `simpan_hasil()` notebook 1 menit. |
| "Kedua model harus ber-horizon sama" | Pilih dua model dengan horizon sama, misalnya keduanya `msife 10 menit`. |
| Lintasan tergambar di atas daratan | Garis pantai luring kasar di alur sempit. Pilih lapisan daring di pojok peta. |
| Perubahan `.env` tidak berpengaruh di server | Jalankan `php artisan optimize` lagi. |
| Halaman galat 500 | Lihat `storage/logs/laravel.log`; untuk layanan Python `journalctl -u msife-inferensi`. |

## Pustaka pihak ketiga

Chart.js 4.6.1 (MIT), Leaflet 1.9.4 (BSD-2-Clause), fon Barlow (SIL OFL 1.1), garis pantai Natural Earth
(domain publik). Berkas lisensinya ada di `public/vendor/` dan `public/fonts/`.
