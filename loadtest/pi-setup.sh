#!/usr/bin/env bash
# Pierwsza instalacja Food Hall na Raspberry Pi (działa też na każdym Linuksie z Dockerem).
# Uruchom w folderze projektu:  bash loadtest/pi-setup.sh
# Można uruchomić ponownie: baza zostaje, menu jest seedowane od nowa.
set -e
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    echo "Brak pliku .env. Skopiuj go z komputera (krok 4 w loadtest/README.md)."
    exit 1
fi

# Adres, pod którym Pi jest widoczne w sieci (linki i przekierowania w aplikacji).
ip=$(hostname -I | awk '{print $1}')
sed -i "s#^APP_URL=.*#APP_URL=http://$ip:8000#" .env
echo "APP_URL=http://$ip:8000"

docker compose build
docker compose up -d --wait db

run() { docker compose run --rm app "$@"; }
run composer install --no-interaction
run php artisan igniter:up --force
run php artisan db:seed --force
run php artisan vendor:publish --tag=igniter-assets --force
run php artisan igniter:theme-vendor-publish
run php artisan storage:link --force

docker compose up -d
echo
echo "Gotowe. Sklep: http://$ip:8000   Panel: http://$ip:8000/admin"
