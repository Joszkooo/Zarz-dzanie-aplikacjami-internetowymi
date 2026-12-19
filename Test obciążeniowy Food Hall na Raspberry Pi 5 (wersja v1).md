# Test obciążeniowy Food Hall na Raspberry Pi 5 (wersja v1)

Dec 12, 2026 · @Michael

## Podsumowanie

Raspberry Pi 5 z bazową wersją aplikacji (v1) obsługuje płynnie około **50 jednoczesnych klientów**: 95% odpowiedzi przychodzi wtedy w mniej niż 0,9 s. Powyżej tej liczby system nie przyspiesza już obsługi (maksimum ok. **17 żądań na sekundę**), tylko każe czekać: przy 100 klientach mediana czasu odpowiedzi to 3,2 s, przy 200 klientach 10,5 s.

- **Wąskie gardło to procesor, czyli PHP.** Kontener aplikacji zużywał do ok. 330% CPU (3,3 z 4 rdzeni), baza danych do ok. 45% jednego rdzenia.
- **1–4% żądań nie dochodzi do serwera.** Wszystkie błędy to nieudane nawiązanie połączenia, najpewniej po stronie Wi-Fi (`dial: i/o timeout`). Serwer nie zwrócił ani jednego błędu 5xx.
- **Po nagłym szczycie (100 klientów) system wraca do normy w ok. 20 s.**
- **30 minut przy 35 klientach przebiega stabilnie:** bez wzrostu zużycia pamięci, bez throttlingu, temperatura maks. 61,5 °C.
- **Żadne zamówienie nie zginęło:** liczba zamówień w bazie zgadza się z liczbą zamówień potwierdzonych przez k6.

Przyjęte kryterium (95% odpowiedzi poniżej 3 s i mniej niż 1% błędów) spełnia tylko obciążenie 10 klientami. Przy 25–50 klientach czasy są dobre, ale kryterium przekraczają błędy nawiązania połączenia.

## Cel testu i aplikacja

Celem było zmierzyć, ilu jednoczesnych klientów obsłuży aplikacja Food Hall na Raspberry Pi 5 i co ją ogranicza. Wynik to punkt odniesienia (wersja v1) dla kolejnych usprawnień, mierzonych tymi samymi testami.

Food Hall to sklep zbudowany na TastyIgniter 4 (Laravel 13, Livewire 3). Klient zamawia dania z 10 restauracji (80 dań) w jednym koszyku i składa jedno zamówienie z odbiorem na miejscu. Koszyk i składanie zamówienia działają przez Livewire, czyli zapytania `POST /livewire/update`.

## Środowisko testowe

Aplikacja działała na Raspberry Pi, a ruch generował osobny komputer w tej samej sieci lokalnej, żeby generator nie zabierał mocy serwerowi.

| Element | Konfiguracja |
| --- | --- |
| Serwer | Raspberry Pi 5 Model B: BCM2712, 4 rdzenie 2,4 GHz, 8 GB RAM, Raspberry Pi OS 64-bit (jądro 6.12) |
| Sieć | Wi-Fi (Pi podłączone przez `wlan0`), ping z komputera ok. 4 ms |
| Uruchomienie | Docker Compose: kontener PHP 8.3 z `php artisan serve` (wbudowany serwer PHP, 4 procesy) i kontener MySQL 8.4 |
| Konfiguracja aplikacji | deweloperska, bez zmian: `APP_ENV=local`, `APP_DEBUG=true`, sesje i cache w plikach |
| Generator ruchu | k6 (obraz `grafana/k6` w Dockerze) na PC z Windows 11, 20 wątków CPU, 16 GB RAM |
| W tle na Pi | inne projekty autora (nie były zatrzymywane) |
| Temperatura Pi przed testem | 47,7 °C (lunch), 48,8 °C (soak) |

Testy wykonano w nocy 12 grudnia 2026 r., między 01:03 a 02:12.

## Metoda

k6 symuluje klientów, którzy wysyłają te same zapytania co przeglądarka. Każdy wirtualny klient jest nowym odwiedzającym z własną sesją i koszykiem:

1. Otwiera menu: stronę HTML (ok. 240 KB) i jej pliki CSS/JS, które też generuje PHP.
2. Potem robi jedną z trzech rzeczy:
   - 70% klientów tylko ogląda menu i czasem je odświeża,
   - 20% dodaje do koszyka 1–3 dania z losowych restauracji,
   - 10% dodaje dania i składa zamówienie jako gość (płatność przy odbiorze).
3. Między krokami czeka 2–15 s, jak człowiek, który czyta menu albo wypełnia formularz.

| Test | Przebieg | Czas | Pytanie |
| --- | --- | --- | --- |
| smoke | 2 klientów | 1 min | Czy wszystko działa? |
| ramp | 10, 25, 50, 100 i 200 klientów, każdy poziom przez 2 min | 16 min | Ilu klientów system wytrzymuje? |
| lunch | 10 klientów, w 20 s skok do 100 na 3 min, potem znowu 10 | 10 min | Czy po szczycie wraca do normy? |
| soak | stale 35 klientów (ok. 70% z 50) | 30 min | Czy działa stabilnie dłużej? |

**Kryterium „system jeszcze działa”:** 95% odpowiedzi szybszych niż 3 s (p95 < 3 s) i mniej niż 1% nieudanych żądań.

**Co mierzono:**

- k6: czas odpowiedzi (mediana p50, p95, p99), liczbę żądań na sekundę, nieudane żądania, udane i nieudane zamówienia, czas nawiązania połączenia;
- Raspberry Pi, co ok. 6 s: CPU, obciążenie (load average), zajęty RAM, temperaturę, throttling i CPU kontenerów;
- bazę danych po testach: liczbę zapisanych zamówień.

## Wyniki: ramp (ile klientów wytrzymuje)

Do 50 klientów liczba obsłużonych żądań rośnie razem z liczbą klientów, a czasy zostają poniżej 1 s. Od 50 do 200 klientów przepustowość rośnie już tylko z 13,1 do 17,6 żądań/s, a mediana czasu odpowiedzi skacze z 0,31 s do 10,5 s. Procesor Pi dochodzi wtedy do 94%.

| Klienci | Żądania/s | p50 | p95 | p99 | Nieudane żądania | CPU Pi (średnio) | Temp. maks. | Sieć | Udane zamówienia | Kryterium |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 10 | 2,9 | 0,15 s | 0,35 s | 0,39 s | 0,83% | 9% | 56,5 °C | 6,8 Mbit/s | 5 | spełnione |
| 25 | 6,8 | 0,19 s | 0,41 s | 0,49 s | 1,21% | 28% | 53,8 °C | 16,0 Mbit/s | 13 | nie (błędy połączeń) |
| 50 | 13,1 | 0,31 s | 0,86 s | 1,17 s | 1,77% | 65% | 60,4 °C | 30,2 Mbit/s | 31 | nie (błędy połączeń) |
| 100 | 16,6 | 3,23 s | 4,61 s | 4,97 s | 3,42% | 86% | 63,1 °C | 37,7 Mbit/s | 24 | nie (czas i błędy) |
| 200 | 17,6 | 10,48 s | 13,00 s | 13,44 s | 6,23% | 94% | 65,3 °C | 38,9 Mbit/s | 28 | nie (czas i błędy) |

Wartości policzono z sekund, w których liczba klientów była stała (po 2 minuty na poziom). Cały test: 10 876 żądań, 170 udanych zamówień i 24 nieudane. Wszystkie nieudane zamówienia przerwało zerwane połączenie, a nie błąd aplikacji.

*Chart: Powyżej 50 klientów brakuje procesora, a p95 rośnie do ponad 13 s (pomiary k6 i pi-monitor.sh · test ramp, 12.12.2026, 01:03–01:19 · punkty co 10 s)*

Przy 50 klientach procesor ma jeszcze zapas, a p95 nie przekracza 1,1 s. Od ok. 100 klientów procesor stale pracuje na ok. 94%, a czas odpowiedzi rośnie z każdym kolejnym klientem.

## Wyniki: lunch (nagły szczyt)

Po nagłym skoku do 100 klientów czasy rosną ponad dziesięciokrotnie, ale **20 s po końcu szczytu p95 wraca do ok. 0,5 s**, czyli do poziomu sprzed szczytu. System nie „zawiesza się” po przeciążeniu i nie trzeba go restartować.

| Faza | Żądania/s | p50 | p95 | Nieudane żądania | CPU Pi (średnio) | Udane zamówienia |
| --- | --- | --- | --- | --- | --- | --- |
| Przed szczytem (10 klientów) | 3,0 | 0,18 s | 0,48 s | 0,00% | 13% | 10 |
| Szczyt (100 klientów, 3 min) | 15,9 | 1,66 s | 5,68 s | 4,09% | 87% | 49 (7 nieudanych) |
| Po szczycie, 1. minuta | 2,8 | 0,16 s | 0,51 s | 2,98% | 13% | 3 |
| Po szczycie, 2.–3. minuta | 3,1 | 0,18 s | 0,53 s | 0,27% | 16% | 7 |

W 10-sekundowych odcinkach po szczycie p95 wynosiło kolejno 3,3 s, 2,2 s i 0,52 s. Cały test: 4 537 żądań, 79 udanych i 8 nieudanych zamówień. Wszystkie 140 nieudanych żądań to błędy nawiązania połączenia.

## Wyniki: soak (30 minut przy 35 klientach)

Przy 35 klientach system działał równo przez 30 minut. **Zajęty RAM Pi nie rósł** (od 1,63 do 1,71 GB przez cały test), temperatura ustabilizowała się na ok. 61 °C i nie było throttlingu. Całość: p95 = 0,97 s, 15 855 żądań, 269 udanych i 15 nieudanych zamówień.

| Odcinek | Żądania/s | p50 | p95 | Nieudane żądania | Udane zamówienia | CPU Pi (średnio) | Temp. maks. | RAM maks. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 0–5 min | 8,5 | 0,24 s | 2,89 s | 2,00% | 31 | 47% | 60,4 °C | 1 700 MB |
| 5–10 min | 9,0 | 0,24 s | 0,81 s | 1,12% | 45 | 55% | 60,4 °C | 1 686 MB |
| 10–15 min | 9,2 | 0,25 s | 0,82 s | 0,58% | 49 | 61% | 60,9 °C | 1 710 MB |
| 15–20 min | 8,3 | 0,26 s | 0,93 s | 2,82% | 55 | 55% | 60,4 °C | 1 709 MB |
| 20–25 min | 8,3 | 0,25 s | 0,93 s | 1,68% | 39 | 52% | 60,9 °C | 1 697 MB |
| 25–30 min | 9,5 | 0,31 s | 1,11 s | 0,25% | 45 | 67% | 61,5 °C | 1 692 MB |

Wyższe p95 w pierwszych 5 minutach wynika ze startu: wszystkich 35 klientów zaczyna w tej samej sekundzie i jednocześnie pobiera menu z plikami. Odsetek nieudanych żądań zmienia się między odcinkami bez związku z obciążeniem (0,25–2,82%), co pasuje do zakłóceń sieci. Wszystkie 216 nieudanych żądań to błędy nawiązania połączenia.

## Spójność danych

Żadne zamówienie nie zginęło ani nie zostało zapisane podwójnie. Po teście ramp w bazie było 177 zamówień testowych (170 z ramp i 7 ze sprawdzającego testu smoke). Po testach lunch i soak było ich 525, czyli dokładnie 177 + 79 + 269, tyle ile k6 potwierdził jako udane.

Nieudane zamówienia (24 w ramp, 8 w lunch, 15 w soak) nie trafiły do bazy jako złożone. Klient dostał błąd połączenia przed zatwierdzeniem.

## Wnioski

**1. Ogranicza procesor, bo PHP generuje każdą stronę od zera.** Wbudowany serwer PHP (`php artisan serve`) ma tylko 4 procesy, a każde wejście na menu to ok. 39 zapytań SQL i ok. 240 KB HTML budowanego za każdym razem od nowa. Przy 100 i więcej klientach wszystkie 4 rdzenie są zajęte, więc kolejne żądania czekają w kolejce. Dlatego przepustowość stoi na ok. 17 żądaniach/s, a czasy rosną.

**2. Przy tym ruchu Pi obsłuży ok. 50 jednoczesnych klientów.** To około 13 żądań/s i ok. 30 zamówień w 2 minuty przy p95 poniżej 1 s.

**3. Wi-Fi gubi 1–4% połączeń.** Błędy przychodzą falami po kilka sekund i pojawiają się już przy 10–25 klientach, gdy procesor Pi jest prawie wolny. Przy 50 i więcej klientach dochodzą do tego pojedyncze połączenia nawiązywane nawet 7–19 s. Możliwe przyczyny, jeszcze niesprawdzone:

- domyślnie włączone oszczędzanie energii Wi-Fi w Raspberry Pi (power save),
- wbudowany serwer PHP, który pod obciążeniem wolno przyjmuje nowe połączenia.

**4. Każdy nowy klient pobiera ok. 1,4 MB.** Strona menu i pliki CSS/JS nie są kompresowane. Przy 100–200 klientach daje to ok. 38–39 Mbit/s ruchu przez Wi-Fi.

**5. Nie są problemem:**

- RAM: Pi zużywało 1,5–1,7 GB z 8 GB, a pod obciążeniem przybyło mniej niż 200 MB;
- temperatura: maksymalnie 65,3 °C, bez throttlingu;
- baza danych: do ok. 45% jednego rdzenia;
- poprawność: zero błędów serwera (5xx) i zero zgubionych zamówień.

## Plan usprawnień (wersja v2 i dalej)

Każdą zmianę sprawdzimy tym samym testem ramp i porównamy z tabelą v1.

| Zmiana | Co ma poprawić |
| --- | --- |
| nginx + PHP-FPM zamiast `php artisan serve` | więcej procesów PHP naraz i sprawna kolejka połączeń, więc mniej zerwanych połączeń |
| Tryb produkcyjny (`APP_DEBUG=false`, cache konfiguracji, tras i widoków) | krótsze generowanie każdej strony |
| Redis na sesje i cache zamiast plików | mniej operacji na dysku przy każdym żądaniu |
| Cache strony menu i mniej zapytań SQL (dziś ok. 39) | mniejsze zużycie CPU na jedno wejście, wyższa przepustowość |
| Kompresja gzip i cache plików CSS/JS w przeglądarce | mniej danych przez Wi-Fi (dziś ok. 1,4 MB na klienta) |
| Wyłączenie oszczędzania energii Wi-Fi na Pi | sprawdzenie, czy znikną błędy połączeń |

## Ograniczenia testu

- Każdy test wykonano raz, więc nie znamy rozrzutu wyników między powtórzeniami.
- Pi było podłączone przez Wi-Fi, z którego korzystają też inne urządzenia. Na Pi działały w tle inne projekty.
- Proporcje klientów (70/20/10) i czasy namysłu to założenia, a nie dane z prawdziwego ruchu.
- k6 nie uruchamia JavaScriptu i nie pobiera zasobów z zewnętrznych serwerów (czcionki, ikony). Każdy klient jest nowym odwiedzającym bez cache przeglądarki, więc test jest raczej surowszy od rzeczywistości.
- Sieć lokalna ma ping ok. 4 ms. W internecie użytkownik czekałby dłużej o opóźnienie sieci, choć sam serwer pracowałby tak samo.
- RAM mierzono dla całego Pi. Raspberry Pi OS domyślnie nie udostępnia zużycia pamięci przez poszczególne kontenery.
- Ruch generował jeden komputer przez Docker Desktop.

## Załącznik: narzędzia i pliki

Skrypty są w folderze `loadtest/` [repozytorium projektu](https://github.com/Joszkooo/Zarz-dzanie-aplikacjami-internetowymi), a instrukcja krok po kroku w `loadtest/README.md`.

| Plik | Do czego |
| --- | --- |
| `loadtest/pi-setup.sh` | instalacja aplikacji na Raspberry Pi jednym poleceniem |
| `loadtest/foodhall.js` | scenariusz k6: wirtualni klienci i profile smoke, ramp, lunch, soak |
| `loadtest/pi-monitor.sh` | zapis CPU, RAM-u, temperatury i throttlingu Pi do CSV |
| `loadtest/analiza.py` | tabele wyników z surowych pomiarów k6 i Pi |
| `loadtest/wyniki/<test>-v1.html` | raport k6 z wykresami dla każdego testu |
| `loadtest/wyniki/<test>-v1-k6.csv.gz` | wszystkie pomiary k6, sekunda po sekundzie |
| `loadtest/wyniki/<test>-v1.csv` | pomiary z Raspberry Pi |

Przykładowe uruchomienie testu ramp (PowerShell na komputerze generującym ruch):

```powershell
docker run --rm -v "${PWD}/loadtest:/scripts" -p 5665:5665 `
  -e BASE_URL=http://192.168.1.16:8000 -e TEST=ramp `
  -e K6_WEB_DASHBOARD=true -e K6_WEB_DASHBOARD_EXPORT=/scripts/wyniki/ramp-v1.html `
  grafana/k6 run --summary-export /scripts/wyniki/ramp-v1.json `
  --out csv=/scripts/wyniki/ramp-v1-k6.csv.gz /scripts/foodhall.js
```
