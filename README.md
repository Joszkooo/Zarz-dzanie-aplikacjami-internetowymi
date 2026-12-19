# Food Hall – optymalizacja wydajności

> Branch **`optymalizacja`**. Cel: wycisnąć z aplikacji Food Hall na Raspberry Pi 5 jak najwięcej.
> Punktem wyjścia jest test obciążeniowy wersji v1 z 12 grudnia 2026 r.
> Pełny raport: [Test obciążeniowy Food Hall na Raspberry Pi 5 (wersja v1)](<Test obciążeniowy Food Hall na Raspberry Pi 5 (wersja v1).md>).

---

## W skrócie

| | Wersja v1 (stan wyjściowy) |
| --- | --- |
| Płynna obsługa | ok. **50 jednoczesnych klientów** (p95 < 0,9 s) |
| Maksymalna przepustowość | ok. **17 żądań/s** |
| Przy 100 klientach | mediana odpowiedzi **3,2 s** |
| Przy 200 klientach | mediana odpowiedzi **10,5 s** |
| Wąskie gardło | **procesor, czyli PHP** (do 3,3 z 4 rdzeni) |
| Błędy serwera (5xx) | **0** |
| Zgubione zamówienia | **0** |

Aplikacja działa poprawnie, ale wolno. Ten branch zajmuje się tym, żeby działała szybciej.

---

## Czym jest Food Hall

Food Hall to sklep zbudowany na [TastyIgniter 4](https://tastyigniter.com/) (Laravel 13, Livewire 3).
Klient wybiera dania z **10 restauracji (80 dań)**, wkłada je do jednego koszyka i składa jedno zamówienie z odbiorem na miejscu.
Koszyk i składanie zamówienia działają przez Livewire (`POST /livewire/update`).

---

## Co się działo: test wersji v1

### Jak testowaliśmy

Aplikacja stała na **Raspberry Pi 5** (4 rdzenie, 8 GB RAM) w Dockerze, w konfiguracji deweloperskiej „prosto z pudełka”:
`php artisan serve` (wbudowany serwer PHP, 4 procesy), MySQL 8.4, `APP_DEBUG=true`, sesje i cache w plikach.
Pi było podłączone przez Wi-Fi.

Ruch generował osobny komputer narzędziem **k6**. Każdy wirtualny klient zachowywał się jak człowiek:

1. otwiera menu (strona HTML ok. 240 KB plus pliki CSS/JS),
2. potem:
   - **70%** tylko ogląda menu,
   - **20%** dodaje do koszyka 1–3 dania,
   - **10%** dodaje dania i składa zamówienie,
3. między krokami czeka 2–15 s.

Przeprowadziliśmy cztery testy:

| Test | Przebieg | Pytanie |
| --- | --- | --- |
| smoke | 2 klientów, 1 min | Czy wszystko działa? |
| ramp | 10 → 25 → 50 → 100 → 200 klientów, po 2 min | Ilu klientów system wytrzymuje? |
| lunch | 10 klientów, nagły skok do 100 na 3 min, powrót do 10 | Czy po szczycie wraca do normy? |
| soak | stale 35 klientów przez 30 min | Czy działa stabilnie dłużej? |

**Kryterium „system jeszcze działa”:** 95% odpowiedzi poniżej 3 s (p95 < 3 s) i mniej niż 1% nieudanych żądań.

### Co wyszło

**Test ramp, czyli ilu klientów system wytrzymuje:**

| Klienci | Żądania/s | p50 | p95 | Nieudane żądania | CPU Pi |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 10 | 2,9 | 0,15 s | 0,35 s | 0,83% | 9% |
| 25 | 6,8 | 0,19 s | 0,41 s | 1,21% | 28% |
| 50 | 13,1 | 0,31 s | 0,86 s | 1,77% | 65% |
| 100 | 16,6 | 3,23 s | 4,61 s | 3,42% | 86% |
| 200 | 17,6 | 10,48 s | 13,00 s | 6,23% | 94% |

Do 50 klientów wszystko rośnie równo: więcej klientów, więcej obsłużonych żądań, czasy poniżej 1 s.
**Powyżej 50 procesor się kończy.** Przepustowość stoi w miejscu (13 → 17 żądań/s), a klienci po prostu czekają coraz dłużej w kolejce.

**Test lunch, czyli nagły szczyt:** przy 100 klientach czasy rosną ponad dziesięciokrotnie (p95 = 5,7 s),
ale **20 s po końcu szczytu wszystko wraca do normy** (p95 ok. 0,5 s). Nie trzeba niczego restartować.

**Test soak, czyli 30 minut przy 35 klientach:** stabilnie. p95 = 0,97 s, RAM nie rośnie (1,63–1,71 GB),
temperatura maks. 61,5 °C, bez throttlingu.

**Spójność danych:** liczba zamówień w bazie zgadza się co do sztuki z liczbą zamówień potwierdzonych przez k6.
Nic nie zginęło i nic nie zapisało się podwójnie.

---

## Diagnoza: co nas spowalnia

1. **PHP generuje każdą stronę od zera.** Każde wejście na menu to ok. **39 zapytań SQL** i ok. **240 KB HTML** budowanego za każdym razem od nowa.
2. **Tylko 4 procesy PHP.** `php artisan serve` to serwer deweloperski. Gdy 4 procesy są zajęte, reszta żądań czeka w kolejce.
3. **Tryb deweloperski.** `APP_DEBUG=true`, brak cache konfiguracji, tras i widoków. Każde żądanie robi więcej pracy, niż musi.
4. **Sesje i cache w plikach.** Każde żądanie czyta i zapisuje pliki na dysku.
5. **Brak kompresji.** Każdy nowy klient pobiera ok. **1,4 MB** bez gzipa. Przy 100–200 klientach to ok. 38–39 Mbit/s przez Wi-Fi.
6. **Wi-Fi gubi 1–4% połączeń.** Błędy pojawiają się już przy 10–25 klientach, gdy procesor jest prawie wolny. Podejrzani: oszczędzanie energii Wi-Fi na Pi oraz wbudowany serwer PHP, który pod obciążeniem wolno przyjmuje połączenia.

**Co nie jest problemem:** RAM (1,5–1,7 GB z 8 GB), temperatura (maks. 65,3 °C), baza danych (do ok. 45% jednego rdzenia) i poprawność działania.

---

## Plan optymalizacji

Zmieniamy **jedną rzecz naraz** i po każdej zmianie puszczamy **ten sam test ramp**, żeby było widać, ile dała.

| # | Zmiana | Co ma poprawić |
| --- | --- | --- |
| 1 | Tryb produkcyjny: `APP_DEBUG=false`, cache konfiguracji, tras i widoków | krótsze generowanie każdej strony |
| 2 | nginx + PHP-FPM zamiast `php artisan serve` | więcej procesów PHP naraz, sprawna kolejka połączeń, mniej zerwanych połączeń |
| 3 | Redis na sesje i cache zamiast plików | mniej operacji na dysku przy każdym żądaniu |
| 4 | Cache strony menu i mniej zapytań SQL (dziś ok. 39) | mniej CPU na jedno wejście, wyższa przepustowość |
| 5 | Kompresja gzip i cache plików CSS/JS w przeglądarce | mniej danych przez Wi-Fi (dziś ok. 1,4 MB na klienta) |
| 6 | Wyłączenie oszczędzania energii Wi-Fi na Pi | sprawdzenie, czy znikną błędy połączeń |

Kolejność może się zmienić, jeśli pomiary pokażą coś nowego.

### Do czego dążymy

- przesunąć granicę płynnej obsługi wyraźnie powyżej **50 klientów**,
- podnieść przepustowość ponad **17 żądań/s**,
- zejść z nieudanymi żądaniami poniżej **1%**, żeby spełnić kryterium także przy 25–50 klientach,
- zachować to, co już działa: **zero błędów 5xx i zero zgubionych zamówień**.

### Tabela postępu

Uzupełniana po każdej zmianie (test ramp, wartości dla 50 / 100 klientów).

| Wersja | Zmiana | Żądania/s (maks.) | p95 przy 50 | p95 przy 100 | Nieudane przy 50 | Uwagi |
| --- | --- | ---: | ---: | ---: | ---: | --- |
| **v1** | stan wyjściowy | 17,6 | 0,86 s | 4,61 s | 1,77% | wąskie gardło: CPU/PHP |
| v2 | | | | | | |
| v3 | | | | | | |

---

## Jak powtórzyć pomiar

Wszystkie narzędzia są w folderze [`loadtest/`](loadtest/), a instrukcja krok po kroku w [`loadtest/README.md`](loadtest/README.md).

| Plik | Do czego |
| --- | --- |
| `loadtest/pi-setup.sh` | instalacja aplikacji na Raspberry Pi jednym poleceniem |
| `loadtest/foodhall.js` | scenariusz k6: wirtualni klienci i profile smoke, ramp, lunch, soak |
| `loadtest/pi-monitor.sh` | zapis CPU, RAM-u, temperatury i throttlingu Pi do CSV |
| `loadtest/analiza.py` | tabele wyników z surowych pomiarów k6 i Pi |
| `loadtest/wyniki/` | wyniki testów (`<test>-v1.*`; kolejne wersje jako `<test>-v2.*` itd.) |

Przykład: test ramp dla nowej wersji (PowerShell na komputerze generującym ruch):

```powershell
docker run --rm -v "${PWD}/loadtest:/scripts" -p 5665:5665 `
  -e BASE_URL=http://192.168.1.16:8000 -e TEST=ramp `
  -e K6_WEB_DASHBOARD=true -e K6_WEB_DASHBOARD_EXPORT=/scripts/wyniki/ramp-v2.html `
  grafana/k6 run --summary-export /scripts/wyniki/ramp-v2.json `
  --out csv=/scripts/wyniki/ramp-v2-k6.csv.gz /scripts/foodhall.js
```

Żeby porównanie było uczciwe, kolejne testy robimy w tych samych warunkach co v1: to samo Pi, ta sama sieć, ten sam scenariusz.

---

## O TastyIgniter

Aplikacja jest zbudowana na [TastyIgniter](https://tastyigniter.com/), platformie do zamówień online dla restauracji.
Dokumentacja: [tastyigniter.com/docs](https://tastyigniter.com/docs), instalacja: [Installation Guide](https://tastyigniter.com/docs/installation).
