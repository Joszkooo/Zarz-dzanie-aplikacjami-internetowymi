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
# Do wersji v1 kontener działał jako root. Teraz PHP działa jako użytkownik 1000,
# więc oddajemy mu pliki, które root zostawił w vendor/, storage/ i public/vendor/ (opublikowane zasoby).
# public/vendor/ tworzymy, bo przy pierwszej instalacji jeszcze go nie ma. Przy kolejnych uruchomieniach nic się nie zmienia.
docker compose run --rm --user root app sh -c 'mkdir -p /app/public/vendor && chown -R 1000:1000 /app/vendor /app/storage /app/bootstrap/cache /app/public/vendor'
# Cache konfiguracji, tras i zdarzeń z poprzedniego uruchomienia: usuwamy, żeby polecenia poniżej czytały aktualny .env
# (na końcu "php artisan optimize" tworzy go od nowa)
rm -f bootstrap/cache/config.php bootstrap/cache/routes-*.php bootstrap/cache/events.php

run() { docker compose run --rm app "$@"; }
# Na Pi bez pakietów deweloperskich (phpunit itd.), z zoptymalizowanym autoloaderem. Testy uruchamiamy na PC.
run composer install --no-interaction --no-dev --optimize-autoloader
run php artisan igniter:up --force
run php artisan db:seed --force
# Czcionka Inter do storage/app/public/fonts (potem serwuje ją nginx, bez Google Fonts)
run php artisan google-fonts:fetch
run php artisan vendor:publish --tag=igniter-assets --force
run php artisan igniter:theme-vendor-publish
run php artisan storage:link --force
# livewire.min.js jako zwykły plik w public/vendor/livewire (serwuje go nginx, nie PHP)
run php artisan livewire:publish --assets

# Tryb produkcyjny: konfiguracja, trasy, zdarzenia i widoki w cache
run php artisan optimize

docker compose up -d --build
# OPcache nie sprawdza zmian w plikach (tryb produkcyjny), a nginx czyta konfigurację tylko przy starcie:
# restart, żeby działał nowy kod, nowa konfiguracja z cache i nowa konfiguracja nginx
docker compose restart app web
echo
echo "Gotowe. Sklep: http://$ip:8000   Panel: http://$ip:8000/admin"
