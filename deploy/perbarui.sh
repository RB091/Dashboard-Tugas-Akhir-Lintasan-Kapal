#!/usr/bin/env bash
# Memperbarui dashboard di server setelah kode baru disalin (git pull, rsync, atau unggah zip).
# Jalankan dari folder project:  bash deploy/perbarui.sh
set -euo pipefail

cd "$(dirname "$0")/.."

echo "1/5 Dependensi PHP"
composer install --no-dev --optimize-autoloader --no-interaction

echo "2/5 Migrasi basis data"
php artisan migrate --force

echo "3/5 Cache konfigurasi, rute, dan tampilan"
php artisan optimize

echo "4/5 Dependensi Python"
if [ -x python-service/.venv/bin/pip ]; then
    python-service/.venv/bin/pip install --quiet -r python-service/requirements.txt
else
    echo "    .venv belum ada; lihat README bagian layanan Python."
fi

echo "5/5 Jalankan ulang layanan"
if command -v systemctl >/dev/null 2>&1; then
    sudo systemctl restart msife-inferensi || echo "    layanan msife-inferensi belum terpasang"
    sudo systemctl reload php8.3-fpm || true
fi

php artisan dashboard:periksa || true
