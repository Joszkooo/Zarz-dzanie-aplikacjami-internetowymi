# Food Hall na Raspberry Pi i testy obciążeniowe

Aplikacja działa na Raspberry Pi. Ruch generuje komputer (PC) programem k6.
Pi zajmuje się tylko obsługą klientów, więc generator nie zabiera mu mocy.

| Plik | Do czego |
|---|---|
| `pi-setup.sh` | instalacja aplikacji na Pi jednym poleceniem |
| `foodhall.js` | scenariusz k6: wirtualni klienci przeglądają menu, dodają do koszyka, zamawiają |
| `pi-monitor.sh` | zapis CPU, RAM-u i temperatury Pi do pliku CSV w trakcie testu |
| `wyniki/` | tu trafiają raporty z testów |

Od wersji v3 aplikacja działa za nginx z PHP-FPM (`compose.yaml`: usługi `web`, `app`, `db`).
To punkt odniesienia. Usprawnienia (nginx, Redis itd.) robimy później i porównujemy z tym wynikiem.

---

## Część A: instalacja na Raspberry Pi

### 1. Podłącz Pi kablem
Przez Wi-Fi zmierzylibyśmy głównie Wi-Fi. Po podłączeniu kabla Pi dostanie nowy adres IP.
Najlepiej, żeby PC też był na kablu.

W poleceniach poniżej `IP_PI` oznacza adres Pi, np. `192.168.1.16`.

### 2. Zaloguj się na Pi z PC
```bash
ssh joszko@IP_PI
hostname -I        # pierwszy adres na liście to IP_PI
```

### 3. Sprawdź, co już działa na Pi, i zainstaluj Dockera
Na Pi działają też inne projekty. Najpierw sprawdź:
```bash
docker --version          # jeśli Docker już jest, pomiń instalację poniżej
ss -tlnp | grep ':8000 '  # pusto = port 8000 wolny
free -h                   # ile RAM-u jest wolne (Food Hall potrzebuje ok. 1-1,5 GB)
```
Instalacja Dockera, tylko jeśli go nie ma:
```bash
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
exit
```
Zaloguj się ponownie (`ssh joszko@IP_PI`) i sprawdź: `docker run --rm hello-world`.

### 4. Pobierz projekt (na Pi)
```bash
git clone https://github.com/Joszkooo/Zarz-dzanie-aplikacjami-internetowymi.git ~/foodhall
```

### 5. Skopiuj plik `.env` z PC (na PC, PowerShell, w folderze projektu)
```powershell
scp .env joszko@IP_PI:~/foodhall/.env
```
`.env` nie jest w repozytorium, bo zawiera klucz aplikacji.

### 6. Zainstaluj aplikację (na Pi)
```bash
cd ~/foodhall
bash loadtest/pi-setup.sh
```
Za pierwszym razem trwa to około 10-15 minut (kompilacja rozszerzeń PHP).
Skrypt sam ustawia adres Pi w `.env`, stawia bazę i wgrywa restauracje i dania.

### 7. Sprawdź w przeglądarce na PC
- Sklep: `http://IP_PI:8000`. Złóż jedno zamówienie ręcznie.
- Panel: `http://IP_PI:8000/admin`, login `admin@example.com`, hasło `123456`.

### Później
- Nowa wersja z GitHuba: `cd ~/foodhall && git pull && bash loadtest/pi-setup.sh`
  (tryb produkcyjny: cache konfiguracji i tras trzeba odświeżyć, a OPcache nie widzi zmian w plikach bez restartu `app`).
- Zmiana w `.env`: `docker compose run --rm app php artisan optimize && docker compose restart app`.
- Liczba procesów PHP: `FPM_MAX_CHILDREN=8` w `.env`, potem `docker compose up -d app && docker compose restart web` (wartość domyślna to 8).
- Zmienił się adres IP Pi: uruchom ponownie `bash loadtest/pi-setup.sh`.
- Koniec testów na dziś: `cd ~/foodhall && docker compose stop` zwalnia procesor i RAM (dane zostają).
- Pi się zrestartowało: kontenery same nie wstają. Uruchom `cd ~/foodhall && docker compose up -d`. Od v2 sprawdź też `iw wlan0 get power_save` (musi być `off`).

---

## Część B: testy obciążeniowe

### Jak wygląda wirtualny klient
Każdy klient wchodzi na menu (strona i jej pliki CSS/JS), a potem:
- 70% tylko ogląda i czasem odświeża stronę,
- 20% dodaje 1-3 dania do koszyka,
- 10% dodaje dania i składa zamówienie jako gość (płatność przy odbiorze).

Między krokami klient czeka kilka sekund, jak człowiek. Każdy klient ma własną sesję i koszyk.

### Profile testów
| `TEST=` | Przebieg | Czas | Odpowiada na pytanie |
|---|---|---|---|
| `smoke` | 2 klientów | 1 min | Czy wszystko działa? |
| `ramp` | 10, 25, 50, 100, 200 klientów, schodkami | ok. 17 min | Ilu klientów system wytrzymuje? |
| `lunch` | 10, nagle `PEAK` (domyślnie 100), znowu 10 | ok. 10 min | Czy po szczycie wraca do normy? |
| `soak` | stale `VUS` (domyślnie 40) klientów | 30 min | Czy wytrzymuje długo (temperatura, pamięć)? |

**Granica "jeszcze działa":** 95% odpowiedzi poniżej 3 s i mniej niż 1% błędów.
k6 pokazuje to na końcu jako ✓ albo ✗.

### Procedura jednego testu

**1. Na Pi, w osobnym oknie SSH, uruchom zapis parametrów:**
```bash
cd ~/foodhall
bash loadtest/pi-monitor.sh loadtest/wyniki/ramp-v1.csv
```

**2. Na PC (PowerShell, w folderze projektu) uruchom k6.** k6 działa w Dockerze, nic nie trzeba instalować:
```powershell
docker run --rm -v "${PWD}/loadtest:/scripts" -p 5665:5665 `
  -e BASE_URL=http://IP_PI:8000 -e TEST=ramp `
  -e K6_WEB_DASHBOARD=true -e K6_WEB_DASHBOARD_EXPORT=/scripts/wyniki/ramp-v1.html `
  grafana/k6 run --summary-export /scripts/wyniki/ramp-v1.json `
  --out csv=/scripts/wyniki/ramp-v1-k6.csv.gz /scripts/foodhall.js
```
W trakcie testu wykresy na żywo są pod `http://localhost:5665`.
Po teście w `loadtest/wyniki/` są: raport k6 z wykresami (`.html`), podsumowanie (`.json`)
i wszystkie pomiary sekunda po sekundzie (`-k6.csv.gz`, z nich powstaje raport).

**3. Po teście:**
- Na Pi zatrzymaj monitor (`Ctrl+C`) i skopiuj CSV na PC (PowerShell):
  `scp joszko@IP_PI:~/foodhall/loadtest/wyniki/ramp-v1.csv loadtest/wyniki/`
- Policz tabelę wyników (na PC): `python loadtest/analiza.py loadtest/wyniki/ramp-v1`
  Pokazuje dla każdej liczby klientów: żądania na sekundę, czasy p50/p95/p99, błędy, zamówienia, CPU i temperaturę Pi.
- Sprawdź, czy żadne zamówienie nie zginęło. Liczba z bazy ma się zgadzać z sumą `orders_ok` z kolejnych testów:
  ```bash
  docker compose exec db mysql -ufoodhall -pfoodhall foodhall -e "select count(*) from orders where email like 'k6-%' and status_id > 0"
  ```

**4. Przed następnym testem** usuń sesje testowe, zrestartuj aplikację i poczekaj, aż Pi ostygnie (poniżej ok. 50°C):
```bash
docker compose exec redis redis-cli -n 0 flushdb   # sesje testowe (od v6 sesje są w Redisie, baza 0)
docker compose restart app web   # web: nginx łączy się z kontenerem app tylko przy starcie
vcgencmd measure_temp
```

### Zapisz warunki testu (do raportu)
Pi na kablu czy Wi-Fi, chłodzenie (wentylator/obudowa), czy inne projekty na Pi działały, temperatura przed startem.

Od wersji v2 na Pi jest wyłączone oszczędzanie energii Wi-Fi (`bash loadtest/pi-wifi.sh`). Sprawdzenie: `iw wlan0 get power_save` → `off` (przed każdym testem i po każdym restarcie Pi).

### Kolejność testów
1. `smoke`: wszystkie ✓? Jeśli nie, szukamy błędu, zanim pójdziemy dalej.
2. `ramp`: na wykresie widać, przy ilu klientach czasy przekraczają 3 s albo pojawiają się błędy. To jest **maksimum**.
3. `lunch` z `-e PEAK=<maksimum>`.
4. `soak` z `-e VUS=<ok. 70% maksimum>`.

Nazwy plików: `<test>-v1` dla obecnej wersji, `-v2`, `-v3` po kolejnych usprawnieniach.

### Co zapisać po każdym teście
| | Skąd |
|---|---|
| maks. liczba klientów spełniająca granicę | wykres k6 (`ramp`) |
| żądania na sekundę (`http_reqs`) | podsumowanie k6 |
| czas p95 i p99 (`http_req_duration`) | podsumowanie k6 |
| odsetek błędów (`http_req_failed`) | podsumowanie k6 |
| zamówienia OK / nieudane (`orders_ok`, `orders_failed`) | podsumowanie k6 + baza |
| CPU, RAM, maks. temperatura, throttling | CSV z `pi-monitor.sh` (`throttled` inne niż `0x0` = Pi zwolniło z gorąca lub przez zasilanie) |

### Przydatne
- Sam scenariusz zamówienia: dodaj `-e ONLY=order` (także `cart` albo `browse`).
- Szczegóły błędów Livewire w konsoli: `-e DEBUG=1`.
- Logi aplikacji na Pi: `docker compose logs app --tail 50` i `storage/logs/laravel.log`.
