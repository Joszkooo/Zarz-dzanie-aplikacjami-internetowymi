# Optymalizacja Food Hall na Raspberry Pi 5: plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Cel:** usunąć wąskie gardła wersji v1, czyli podnieść przepustowość ponad ok. 17 żądań/s i przesunąć granicę płynnej obsługi wyraźnie powyżej 50 jednoczesnych klientów, bez zmiany działania sklepu dla klienta.

**Architektura:** najpierw narzędzia pomiaru: nagłówek `Server-Timing`, skrypt porównujący wersje i Lighthouse dla frontendu. Potem po kolei, jedna zmiana na wersję:

- wyłączenie oszczędzania energii Wi-Fi,
- nginx + PHP-FPM z dostrojonym OPcache zamiast `php artisan serve`,
- pliki CSS/JS z cache nginx zamiast PHP, plus kompresja,
- tryb produkcyjny Laravela,
- Redis na sesje i cache,
- cache gotowego HTML menu,
- poprawki frontendu z raportu Lighthouse: czcionki i ikony z własnego serwera, bez zbędnej mapy, dostępność, SEO.

Każdą wersję mierzą ten sam test ramp (serwer pod obciążeniem) i Lighthouse (jak strona ładuje się u jednego klienta).

**Stack:** PHP 8.3 (FPM), Laravel 13, TastyIgniter 4.4 (motyw Orange), Livewire 3.8, MySQL 8.4, nginx 1.27, Redis 7, Docker Compose, k6, Lighthouse 13.9.1 (przez `npx`, Chrome na PC), Python 3 (analiza wyników).

## Diagnoza, na której opiera się plan

Liczby z testu v1 i z analizy kodu TastyIgniter (`vendor/tastyigniter/*`):

| Obserwacja | Skąd | Wniosek |
| --- | --- | --- |
| 58% wszystkich żądań (9 204 z 15 855 w teście soak) to pliki CSS/JS: 3 na każde wejście na menu (`/_assets/app.css`, `/_assets/app.js`, `livewire.min.js`) | `soak-v1-k6.csv.gz` | Pliki statyczne zajmują procesy PHP |
| `/_assets/...` obsługuje `AssetController`, a `combineGetContents()` przy każdym żądaniu bez nagłówka `If-None-Match` składa pliki od nowa (`prepareCombiner()->dump()`). Odpowiedź nie ma `max-age`. | `core/src/System/Traits/CombinesAssets.php` | Każdy nowy klient = 2 pełne starty Laravela + sklejanie ok. 1 MB tekstu |
| `livewire.min.js` serwuje trasa Laravela, bo zasoby Livewire nie są opublikowane do `public/vendor/livewire` | `livewire/src/Mechanisms/FrontendAssets/FrontendAssets.php:238` | Trzeci plik przez PHP |
| Strona menu: p50 = 694 ms przy 35 klientach; 80 dań renderowanych za każdym razem (`includes/menu/grouped.blade.php`, `item.blade.php`) | k6 + kod | HTML menu nadaje się do cache |
| `php artisan serve` = wbudowany serwer PHP, 4 procesy, `APP_DEBUG=true`, brak cache konfiguracji/tras | `Dockerfile`, `.env` | Serwer i tryb deweloperski |
| Sesje w plikach + loteria GC `[2, 100]`: 2% żądań przegląda katalog z tysiącami plików sesji | `config/session.php` | Redis zamiast plików |
| `CartItem->model` robi `find()` przy każdym odczycie; widok koszyka wywołuje go dla każdej pozycji, a `restaurantOf()` dociąga jeszcze `categories` | `ti-ext-cart/src/CartItem.php:237`, `includes/cartbox/items.blade.php` | N+1 w koszyku |
| Błędy `dial: i/o timeout` (1–4%) już przy 10–25 klientach, gdy CPU jest prawie wolny | raport v1 | Najpierw sprawdzić Wi-Fi (power save), żeby oczyścić pomiary |

### Frontend: Lighthouse 13.9.1 na wersji v1

Pomiar lokalny na PC (`http://localhost:8080/food-hall/menus`), 19.12.2026, po jednym przebiegu. Pomiar na Pi robi Task 1.

| | Telefon (mobile) | Komputer (desktop) |
| --- | ---: | ---: |
| Wydajność | **52** | **73** |
| Dostępność / Dobre praktyki / SEO | 85 / 96 / 83 | 85 / 100 / 83 |
| First Contentful Paint | 4,9 s | 1,4 s |
| Largest Contentful Paint | **11,8 s** | 2,6 s |
| Total Blocking Time | 370 ms | 40 ms |
| Cumulative Layout Shift | 0 | **0,128** |
| Odpowiedź serwera (HTML) | 980 ms | 1 500 ms |
| Pobrane dane | 1 827 KiB | 1 827 KiB |

| Obserwacja Lighthouse | Przyczyna w kodzie | Co z tym robimy |
| --- | --- | --- |
| Brak kompresji (HTML 235 KiB, CSS 348 KiB, JS 426 + 408 KiB) i brak cache (`cacheLifetimeMs: 0`) dla `/_assets/*` | `AssetController`, brak nginx | Task 4 (gzip, `immutable`) |
| `livewire.js` niezminifikowany (111 KiB do oszczędzenia) | Livewire przy `APP_DEBUG=true` serwuje wersję deweloperską | Task 5 (tryb produkcyjny) |
| Odpowiedź serwera 980–1 500 ms | PHP (patrz wyżej) | Taski 3–7 |
| Żądania blokujące renderowanie do innych serwerów: Google Fonts (Inter w 9 grubościach), Font Awesome z cdnjs (100 KiB CSS + 153 KiB czcionki), Leaflet z unpkg | `ti-theme-orange/resources/views/includes/head.blade.php` (Font Awesome na sztywno z CDN; sprawdza `$theme->font['download']`, a motyw zapisuje ustawienie jako `font-download`, więc pobieranie czcionek lokalnie nigdy nie działa); Leaflet dodaje `SearchesNearby::mountSearchesNearby()` w `FulfillmentModal` (mapa adresu dostawy) | Task 8 |
| 80 przycisków „+” bez dostępnej nazwy | nasz widok `includes/menu/item.blade.php` (przycisk z samą ikoną) | Task 8 |
| Kolejność nagłówków: `h6` (danie) bezpośrednio pod `h3` (restauracja) | nasz widok `includes/menu/item.blade.php` | Task 8 |
| `user-scalable=no`, `maximum-scale=1` w viewport (blokuje powiększanie) | `ti-theme-orange/resources/meta/assets.json` | Task 8 |
| Kontrast: `.text-muted` #868e96 (3,32:1), `.text-success` #28a745 (3,13:1), kolor główny #ff4900 (3,38:1) | kolory motywu | Task 8 (szary, zielony); kolor główny: decyzja autora (Dalsze kroki) |
| CLS 0,128 na komputerze: logo bez rozmiarów (`img.img-logo` ma tylko `height`) i podmiana czcionki Inter | `includes/header.blade.php` motywu, Google Fonts | Task 8 |
| Brak `meta description`; link `javascript:void(0)` w banerze cookies | strona menu motywu bez opisu; `includes/eucookiebanner.blade.php` | Task 8 |
| Nieużywany CSS (319 z 348 KiB) i JS (332 z 426 KiB w `app.js`) | motyw Orange ładuje cały Bootstrap, jQuery itd. | Dalsze kroki (wymaga przebudowy paczek motywu) |
| Strona nie trafia do bfcache (`Cache-Control: no-store`) | strona z sesją i tokenem CSRF | świadomie bez zmian |

k6 pobiera tylko HTML, `/_assets/*` i Livewire, bez czcionek i plików z innych serwerów. Poprawki z Taska 8 nie zmieniają więc porównania testów ramp, tylko wyniki Lighthouse.

## Global Constraints

- Scenariusz k6 `loadtest/foodhall.js` **się nie zmienia** (te same kroki, proporcje 70/20/10, czasy namysłu). Inaczej porównanie z v1 traci sens.
- Adres testu się nie zmienia: `BASE_URL=http://<IP_PI>:8000` (port 8000 na Pi).
- Warunki jak w v1: to samo Raspberry Pi 5, to samo Wi-Fi, ten sam komputer z k6. Temperatura Pi przed testem poniżej ok. 50 °C. Zapisujemy, czy inne projekty na Pi działały.
- Klient widzi ten sam sklep: te same strony, koszyk, zamówienia, teksty.
- W każdym teście: **0 odpowiedzi 5xx i 0 zgubionych zamówień** (liczba w bazie = suma `orders_ok`).
- Jedna zmiana = jedna wersja (`v2`, `v3`…) = jeden test ramp, porównany z v1 i z poprzednią wersją.
- Wersje pakietów bez zmian (`composer.lock`): PHP 8.3, Laravel 13, TastyIgniter 4.4, Livewire 3.8. Nie edytujemy `vendor/`. Widoki nadpisujemy w `resources/views/foodhall`, logikę dodajemy w `app/`.
- **Commity robi wyłącznie autor projektu.** Agent wykonujący plan nie uruchamia `git commit` ani `git push`, nie dodaje `Co-Authored-By` ani innych dopisków o Claude. Krok „Checkpoint” oznacza: zmiany są gotowe, autor sam decyduje o commicie.
- Komentarze w kodzie, komunikaty i dokumentacja po polsku, jak w reszcie repozytorium.
- Testy PHP uruchamiamy na PC w kontenerze (`docker compose exec app php artisan test …`) na zaseedowanej bazie deweloperskiej. Testy z bazą używają `DatabaseTransactions`, więc niczego trwale nie zmieniają.
- Lokalnie na PC aplikacja działa pod `http://localhost:8080`: port 8000 zajmuje inny projekt, a mapowanie ustawia lokalny `compose.override.yaml`, wykluczony w `.git/info/exclude`. W `compose.yaml` zostaje port 8000 dla Pi. Każda zmiana usługi `app` w `compose.yaml` musi zostawić działający ten override (lokalnie: `ports: !override ["8080:8000"]` przed v3, `web` z `["8080:80"]` od v3).
- Lighthouse: zawsze strona `/food-hall/menus` na Pi (`http://<IP_PI>:8000`), 3 przebiegi mobile i 3 desktop, porównujemy medianę. Uruchamiamy tylko na nieobciążonym Pi, po teście ramp i ostygnięciu, z tym samym Chrome na PC. Wersja Lighthouse przypięta: `lighthouse@13.9.1`.

## Struktura plików

| Plik | Status | Odpowiedzialność |
| --- | --- | --- |
| `app/Support/RequestProfiler.php` | nowy | liczy zapytania SQL i czas żądania |
| `app/Http/Middleware/ServerTiming.php` | nowy | dopisuje nagłówek `Server-Timing` (gdy `PERF_TIMING=true`) |
| `app/Http/Kernel.php` | zmiana | rejestruje `ServerTiming` jako pierwszy globalny middleware |
| `app/Providers/AppServiceProvider.php` | zmiana | podpina profiler pod zapytania SQL; czyści cache menu po zmianie danych |
| `config/app.php` | zmiana | klucz `perf_timing` |
| `app/Support/MenuCache.php` | nowy | wersjonowany cache menu (klucz, TTL, unieważnianie) |
| `app/FoodHall.php` | zmiana | restauracje z cache; grupowanie koszyka bez N+1 |
| `resources/views/foodhall/includes/menu/grouped.blade.php` | zmiana | zwraca HTML menu z cache |
| `resources/views/foodhall/includes/menu/grouped-content.blade.php` | nowy | dotychczasowa treść `grouped.blade.php` (renderowanie menu) |
| `resources/views/foodhall/includes/cartbox/items.blade.php` | zmiana | używa `FoodHall::groupCartByRestaurant()` |
| `tests/Feature/ServerTimingTest.php`, `MenuCacheTest.php`, `FoodHallTest.php`, `MenuPageCacheTest.php` | nowe | testy powyższych |
| `Dockerfile` | zmiana | obraz `php:8.3-fpm` + rozszerzenie `redis` + konfiguracja PHP/FPM |
| `docker/php/php.ini` | nowy | OPcache, realpath cache |
| `docker/php/www.conf` | nowy | pula PHP-FPM |
| `docker/nginx/default.conf` | nowy | nginx: PHP-FPM, pliki statyczne, cache `/_assets`, gzip |
| `compose.yaml` | zmiana | usługi `web` (nginx), `app` (FPM), `db`, `redis` |
| `loadtest/pomiar.ps1` | nowy | uruchamia test k6 z nazwami plików `<test>-<wersja>` |
| `loadtest/lighthouse.ps1` | nowy | 3 przebiegi Lighthouse mobile + 3 desktop dla strony menu |
| `loadtest/lighthouse_podsumowanie.py` + `loadtest/test_lighthouse_podsumowanie.py` | nowe | mediana z raportów Lighthouse, porównanie wersji + testy |
| `.gitignore` | zmiana | pełne raporty Lighthouse (`loadtest/wyniki/lighthouse/`) poza repozytorium; podsumowania `lighthouse-<wersja>.json` w repozytorium |
| `resources/views/foodhall/includes/head.blade.php` | nowy | nadpisuje `<head>` motywu: viewport, opis, czcionki i ikony z własnego serwera, bez Leaflet, poprawki kontrastu i logo |
| `resources/views/foodhall/includes/scripts.blade.php` | nowy | nadpisuje skrypty motywu: bez Leaflet |
| `resources/views/foodhall/includes/eucookiebanner.blade.php` | nowy | baner cookies z `<button>` zamiast `javascript:void(0)` |
| `resources/views/foodhall/includes/menu/item.blade.php` | zmiana | nazwa przycisku „+” dla czytników ekranu, nagłówek dania `h4` |
| `public/fonts/fontawesome/` | nowy | Font Awesome 6.5.1 (CSS + woff2 + licencja) z własnego serwera |
| `database/seeders/FoodHallSeeder.php` | zmiana | czcionka Inter pobierana lokalnie, tylko używane grubości |
| `tests/Feature/FrontendHeadTest.php` | nowy | testy poprawek frontendu w HTML strony menu |
| `loadtest/porownaj.py` + `loadtest/test_porownaj.py` | nowe | tabela porównania dwóch wersji + testy |
| `loadtest/sprawdz-assets.sh` | nowy | sprawdza nagłówki plików CSS/JS (cache, gzip) |
| `loadtest/pi-wifi.sh` | nowy | wyłącza oszczędzanie energii Wi-Fi na Pi |
| `loadtest/pi-setup.sh` | zmiana | uprawnienia, publikacja zasobów Livewire, tryb produkcyjny |
| `loadtest/README.md`, `README.md` | zmiana | nowe polecenia i tabela postępu |

---

### Task 1: Narzędzia pomiaru (Server-Timing, porównanie wersji, skrypt k6, Lighthouse)

Bez tego nie zobaczymy, ile dała każda zmiana. Kod aplikacji działa jak dotąd, a nagłówek jest domyślnie wyłączony.

**Files:**
- Create: `app/Support/RequestProfiler.php`
- Create: `app/Http/Middleware/ServerTiming.php`
- Modify: `app/Http/Kernel.php` (tablica `$middleware`)
- Modify: `app/Providers/AppServiceProvider.php` (metoda `register()`)
- Modify: `config/app.php` (po kluczu `'debug'`)
- Create: `tests/Feature/ServerTimingTest.php`
- Create: `loadtest/porownaj.py`
- Create: `loadtest/test_porownaj.py`
- Create: `loadtest/pomiar.ps1`
- Create: `loadtest/lighthouse_podsumowanie.py`
- Create: `loadtest/test_lighthouse_podsumowanie.py`
- Create: `loadtest/lighthouse.ps1`
- Modify: `.gitignore`

**Interfaces:**
- Produces: `.\loadtest\lighthouse.ps1 -Wersja <vN> [-Pi <ip>] [-Url <adres>] [-Przebiegi 3]`: raporty `loadtest/wyniki/lighthouse/lighthouse-<vN>-<mobile|desktop>-<n>.report.{json,html}` i podsumowanie `loadtest/wyniki/lighthouse-<vN>.json`
- Produces: `python loadtest/lighthouse_podsumowanie.py <vN>` (podsumowanie) i `python loadtest/lighthouse_podsumowanie.py <vA> <vB>` (porównanie); funkcje `summarize_report(report: dict) -> dict`, `median_summary(list[dict]) -> dict`, `summarize_version(wersja: str, folder: Path) -> dict`, `table(a: dict, b: dict | None = None) -> str`
- Produces: `App\Support\RequestProfiler` (singleton) z `public int $queries`, `public float $dbMs`, `record(QueryExecuted $query): void`, `header(): string`
- Produces: nagłówek `Server-Timing: app;dur=<ms>, db;dur=<ms>;desc="<n> queries"` przy `PERF_TIMING=true`
- Produces: `python loadtest/porownaj.py <prefiks_A> <prefiks_B>` (czyta `<prefiks>-analiza.json` z `analiza.py`); funkcje `change(old, new) -> str`, `compare(a: dict, b: dict) -> str`
- Produces: `.\loadtest\pomiar.ps1 -Test <smoke|ramp|lunch|soak> -Wersja <vN> [-Pi <ip>] [-K6Env 'PEAK=150','VUS=60']`

- [ ] **Step 1: Napisz test skryptu porównującego (Python)**

`loadtest/test_porownaj.py`:

```python
import unittest

from porownaj import change, compare


class ChangeTest(unittest.TestCase):
    def test_percent_change(self):
        self.assertEqual(change(10, 15), '+50%')
        self.assertEqual(change(10, 5), '-50%')

    def test_no_change_without_base(self):
        self.assertEqual(change(0, 5), '')
        self.assertEqual(change(None, 5), '')
        self.assertEqual(change(5, None), '')


class CompareTest(unittest.TestCase):
    A = {'test': 'ramp-v1', 'levels': [
        {'vus': 50, 'rps': 13.1, 'p95': 856.6, 'errors_pct': 1.77, 'cpu_avg': 62.9},
    ]}
    B = {'test': 'ramp-v2', 'levels': [
        {'vus': 50, 'rps': 26.2, 'p95': 428.3, 'errors_pct': 0.5, 'cpu_avg': 40.0},
        {'vus': 100, 'rps': 30.0, 'p95': 900.0, 'errors_pct': 0.4, 'cpu_avg': 70.0},
    ]}

    def test_rows_matched_by_clients(self):
        table = compare(self.A, self.B)
        row50 = next(line for line in table.splitlines() if line.startswith('| 50 |'))
        self.assertIn('| 13,1 | 26,2 | +100% |', row50)
        self.assertIn('| 856,6 | 428,3 | -50% |', row50)
        self.assertIn('| 1,8 | 0,5 | -72% |', row50)

    def test_level_missing_in_one_version(self):
        table = compare(self.A, self.B)
        row100 = next(line for line in table.splitlines() if line.startswith('| 100 |'))
        self.assertIn('| – | 30,0 |  |', row100)

    def test_header_names_versions(self):
        header = compare(self.A, self.B).splitlines()[0]
        self.assertIn('Żądania/s ramp-v1', header)
        self.assertIn('Żądania/s ramp-v2', header)


if __name__ == '__main__':
    unittest.main()
```

- [ ] **Step 2: Uruchom test i sprawdź, że nie przechodzi**

Run (PC, w folderze projektu): `python -m unittest discover -s loadtest -p "test_*.py" -v`
Expected: błąd `ModuleNotFoundError: No module named 'porownaj'`

- [ ] **Step 3: Napisz `loadtest/porownaj.py`**

```python
"""Porównanie dwóch wersji aplikacji na podstawie wyników analiza.py.

Użycie (PC, w folderze projektu):
    python loadtest/porownaj.py loadtest/wyniki/ramp-v1 loadtest/wyniki/ramp-v2

Czyta pliki <prefiks>-analiza.json i wypisuje tabelę Markdown: dla każdej liczby klientów
wartość w wersji A, w wersji B i zmianę w procentach.
"""
import json
import sys
from pathlib import Path

METRICS = [
    ('rps', 'Żądania/s'),
    ('p95', 'p95 [ms]'),
    ('errors_pct', 'Błędy [%]'),
    ('cpu_avg', 'CPU [%]'),
]


def load(prefix):
    return json.loads(Path(f'{prefix}-analiza.json').read_text(encoding='utf-8'))


def fmt(value):
    return '–' if value is None else f'{value:.1f}'.replace('.', ',')


def change(old, new):
    if not old or new is None:
        return ''
    return f'{(new - old) / old * 100:+.0f}%'


def compare(a, b):
    levels_a = {level['vus']: level for level in a['levels']}
    levels_b = {level['vus']: level for level in b['levels']}

    header = ['Klienci']
    for _, label in METRICS:
        header += [f'{label} {a["test"]}', f'{label} {b["test"]}', 'zmiana']

    lines = ['| ' + ' | '.join(header) + ' |', '|' + ' --- |' * len(header)]
    for vus in sorted(set(levels_a) | set(levels_b)):
        row = [str(vus)]
        for key, _ in METRICS:
            old = levels_a.get(vus, {}).get(key)
            new = levels_b.get(vus, {}).get(key)
            row += [fmt(old), fmt(new), change(old, new)]
        lines.append('| ' + ' | '.join(row) + ' |')

    return '\n'.join(lines)


def main(argv):
    if len(argv) != 3:
        print(__doc__)
        return 1
    sys.stdout.reconfigure(encoding='utf-8')
    print(compare(load(argv[1]), load(argv[2])))
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
```

- [ ] **Step 4: Uruchom testy Pythona**

Run: `python -m unittest discover -s loadtest -p "test_*.py" -v`
Expected: `Ran 5 tests … OK`

Na prawdziwych danych: `python loadtest/porownaj.py loadtest/wyniki/ramp-v1 loadtest/wyniki/ramp-v1`
Expected: tabela z 5 wierszami (10, 25, 50, 100, 200 klientów) i zmianami `+0%`.

- [ ] **Step 5: Napisz test nagłówka Server-Timing**

`tests/Feature/ServerTimingTest.php`:

```php
<?php

namespace Tests\Feature;

use Tests\TestCase;

class ServerTimingTest extends TestCase
{
    public function test_adds_server_timing_header_when_enabled(): void
    {
        config(['app.perf_timing' => true]);

        $response = $this->get('/food-hall/menus');

        $response->assertOk();
        $header = (string) $response->headers->get('Server-Timing');
        $this->assertMatchesRegularExpression('/^app;dur=[\d.]+, db;dur=[\d.]+;desc="(\d+) queries"$/', $header);
        preg_match('/desc="(\d+) queries"/', $header, $match);
        $this->assertGreaterThan(0, (int) $match[1]);
    }

    public function test_no_header_when_disabled(): void
    {
        config(['app.perf_timing' => false]);

        $response = $this->get('/food-hall/menus');

        $response->assertOk();
        $this->assertFalse($response->headers->has('Server-Timing'));
    }
}
```

- [ ] **Step 6: Uruchom test i sprawdź, że nie przechodzi**

Run (PC, aplikacja uruchomiona przez `docker compose up -d`): `docker compose exec app php artisan test --filter=ServerTimingTest`
Expected: `test_adds_server_timing_header_when_enabled` FAIL (pusty nagłówek nie pasuje do wzorca), `test_no_header_when_disabled` PASS.

- [ ] **Step 7: Napisz profiler, middleware i konfigurację**

`app/Support/RequestProfiler.php`:

```php
<?php

namespace App\Support;

use Illuminate\Database\Events\QueryExecuted;

/**
 * Liczy zapytania SQL i ich łączny czas w jednym żądaniu (do nagłówka Server-Timing).
 */
class RequestProfiler
{
    public int $queries = 0;

    public float $dbMs = 0.0;

    public readonly float $startedAt;

    public function __construct()
    {
        $this->startedAt = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);
    }

    public function record(QueryExecuted $query): void
    {
        $this->queries++;
        $this->dbMs += $query->time;
    }

    public function header(): string
    {
        return sprintf(
            'app;dur=%.1f, db;dur=%.1f;desc="%d queries"',
            (microtime(true) - $this->startedAt) * 1000,
            $this->dbMs,
            $this->queries,
        );
    }
}
```

`app/Http/Middleware/ServerTiming.php`:

```php
<?php

namespace App\Http\Middleware;

use App\Support\RequestProfiler;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dopisuje nagłówek Server-Timing: czas całego żądania w PHP, czas i liczbę zapytań SQL.
 * Włączany zmienną PERF_TIMING=true w .env. Podczas testów obciążeniowych zostaje wyłączony.
 */
class ServerTiming
{
    public function __construct(protected RequestProfiler $profiler) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('app.perf_timing')) {
            $response->headers->set('Server-Timing', $this->profiler->header());
        }

        return $response;
    }
}
```

`app/Http/Kernel.php`: dodaj jako **pierwszy** element tablicy `$middleware`:

```php
    protected $middleware = [
        \App\Http\Middleware\ServerTiming::class,
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
```

`app/Providers/AppServiceProvider.php`: zastąp metodę `register()` i dodaj importy:

```php
use App\Support\RequestProfiler;
use Illuminate\Database\Events\QueryExecuted;
```

```php
    public function register()
    {
        // Profiler liczy zapytania od początku żądania (także te z uruchamiania TastyIgniter).
        // Samo liczenie jest tanie, nagłówek pojawia się tylko przy PERF_TIMING=true.
        $this->app->singleton(RequestProfiler::class);
        $this->app['events']->listen(QueryExecuted::class, function(QueryExecuted $query) {
            $this->app->make(RequestProfiler::class)->record($query);
        });
    }
```

`config/app.php`: dopisz pod kluczem `'debug'`:

```php
    /*
    | Nagłówek Server-Timing z czasem PHP i liczbą zapytań SQL (App\Http\Middleware\ServerTiming).
    */
    'perf_timing' => (bool)env('PERF_TIMING', false),
```

- [ ] **Step 8: Uruchom testy**

Run: `docker compose exec app php artisan test --filter=ServerTimingTest`
Expected: `2 passed`

Run (cały zestaw): `docker compose exec app php artisan test`
Expected: testy `ServerTimingTest` i `Unit\ExampleTest` przechodzą. `Feature\ExampleTest` może nie przejść już w v1 (`/` przekierowuje na menu, więc jest 302 zamiast 200). To stary błąd, nie skutek tej zmiany: zanotuj wynik i go nie poprawiaj.

- [ ] **Step 9: Napisz `loadtest/pomiar.ps1`**

```powershell
# Uruchamia jeden test k6 (w Dockerze) i zapisuje wyniki jako loadtest/wyniki/<test>-<wersja>.*
# Uruchamiaj w folderze projektu (PowerShell na PC):
#   .\loadtest\pomiar.ps1 -Test smoke -Wersja v2
#   .\loadtest\pomiar.ps1 -Test ramp -Wersja v2 -Pi 192.168.1.16
#   .\loadtest\pomiar.ps1 -Test lunch -Wersja v7 -K6Env 'PEAK=150'
param(
    [Parameter(Mandatory)][ValidateSet('smoke', 'ramp', 'lunch', 'soak')][string]$Test,
    [Parameter(Mandatory)][string]$Wersja,
    [string]$Pi = '192.168.1.16',
    [string[]]$K6Env = @()
)

$name = "$Test-$Wersja"
$extra = foreach ($pair in $K6Env) { '-e'; $pair }

docker run --rm -v "${PWD}/loadtest:/scripts" -p 5665:5665 `
    -e "BASE_URL=http://${Pi}:8000" -e "TEST=$Test" @extra `
    -e K6_WEB_DASHBOARD=true -e "K6_WEB_DASHBOARD_EXPORT=/scripts/wyniki/$name.html" `
    grafana/k6 run --summary-export "/scripts/wyniki/$name.json" `
    --out "csv=/scripts/wyniki/$name-k6.csv.gz" /scripts/foodhall.js
```

- [ ] **Step 10: Zmierz stan wyjściowy (v1) nagłówkiem Server-Timing na Pi**

Na Pi:

```bash
cd ~/foodhall && git pull
grep -q '^PERF_TIMING=' .env || echo 'PERF_TIMING=true' >> .env
sed -i 's/^PERF_TIMING=.*/PERF_TIMING=true/' .env
docker compose restart app
```

Na PC (Git Bash), 5 razy, i zapisz medianę:

```bash
for i in 1 2 3 4 5; do curl -s -o /dev/null -D - http://192.168.1.16:8000/food-hall/menus | grep -i '^server-timing'; done
```

Expected: 5 linii `Server-Timing: app;dur=…, db;dur=…;desc="N queries"`. Zapisz N (oczekiwane ok. 39) oraz medianę `app` i `db`. Na koniec na Pi ustaw `PERF_TIMING=false` i `docker compose restart app`.

- [ ] **Step 11: Napisz test podsumowania Lighthouse**

`loadtest/test_lighthouse_podsumowanie.py`:

```python
import json
import tempfile
import unittest
from pathlib import Path

from lighthouse_podsumowanie import median_summary, summarize_report, summarize_version, table


def fake_report(lcp=2000.0, perf=0.5, url='http://pi:8000/food-hall/menus'):
    audit = lambda value: {'numericValue': value}
    return {
        'finalDisplayedUrl': url,
        'categories': {key: {'score': score} for key, score in
                       [('performance', perf), ('accessibility', 0.85), ('best-practices', 0.96), ('seo', 0.83)]},
        'audits': {
            'first-contentful-paint': audit(1000.0),
            'largest-contentful-paint': audit(lcp),
            'total-blocking-time': audit(300.0),
            'cumulative-layout-shift': audit(0.128),
            'speed-index': audit(1500.0),
            'server-response-time': audit(980.0),
            'total-byte-weight': audit(1024.0 * 1827),
            'network-requests': {'details': {'items': [
                {'url': 'http://pi:8000/food-hall/menus'},
                {'url': 'http://pi:8000/_assets/app.css?v=1'},
                {'url': 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css'},
                {'url': 'data:image/png;base64,AAAA'},
            ]}},
        },
    }


class SummarizeReportTest(unittest.TestCase):
    def test_scores_and_metrics(self):
        summary = summarize_report(fake_report())
        self.assertEqual(summary['performance'], 50)
        self.assertEqual(summary['accessibility'], 85)
        self.assertEqual(summary['lcp_ms'], 2000.0)
        self.assertEqual(summary['transfer_kib'], 1827)
        self.assertAlmostEqual(summary['cls'], 0.128)

    def test_counts_http_requests_and_external_hosts(self):
        summary = summarize_report(fake_report())
        self.assertEqual(summary['requests'], 3)
        self.assertEqual(summary['external_requests'], 1)


class MedianTest(unittest.TestCase):
    def test_median_of_runs(self):
        runs = [summarize_report(fake_report(lcp=value)) for value in (3000.0, 1000.0, 2000.0)]
        self.assertEqual(median_summary(runs)['lcp_ms'], 2000.0)

    def test_summarize_version_reads_report_files(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp) / 'lighthouse'
            folder.mkdir()
            for profile in ('mobile', 'desktop'):
                for n, lcp in enumerate((3000.0, 1000.0, 2000.0), 1):
                    path = folder / f'lighthouse-v1-{profile}-{n}.report.json'
                    path.write_text(json.dumps(fake_report(lcp=lcp)), encoding='utf-8')
            summary = summarize_version('v1', Path(tmp))
        self.assertEqual(summary['mobile']['lcp_ms'], 2000.0)
        self.assertEqual(summary['desktop']['runs'], 3)


class TableTest(unittest.TestCase):
    def test_comparison_shows_change(self):
        a = {'wersja': 'v1', 'mobile': summarize_report(fake_report(lcp=4000.0)), 'desktop': summarize_report(fake_report())}
        b = {'wersja': 'v8', 'mobile': summarize_report(fake_report(lcp=2000.0)), 'desktop': summarize_report(fake_report())}
        text = table(a, b)
        self.assertIn('| LCP [ms] | 4000 | 2000 | -50% |', text)
        self.assertIn('| CLS | 0,128 | 0,128 | +0% |', text)


if __name__ == '__main__':
    unittest.main()
```

- [ ] **Step 12: Uruchom test i sprawdź, że nie przechodzi**

Run: `python -m unittest discover -s loadtest -p "test_*.py" -v`
Expected: 5 testów `porownaj` przechodzi. `test_lighthouse_podsumowanie` kończy się błędem `ModuleNotFoundError: No module named 'lighthouse_podsumowanie'`.

- [ ] **Step 13: Napisz `loadtest/lighthouse_podsumowanie.py`**

```python
"""Podsumowanie raportów Lighthouse (mediana z kilku przebiegów) i porównanie wersji.

Użycie (PC, w folderze projektu):
    python loadtest/lighthouse_podsumowanie.py v1      # wyniki/lighthouse/lighthouse-v1-*.report.json -> wyniki/lighthouse-v1.json
    python loadtest/lighthouse_podsumowanie.py v1 v8   # porównanie wyniki/lighthouse-v1.json i wyniki/lighthouse-v8.json
"""
import json
import statistics
import sys
from pathlib import Path
from urllib.parse import urlparse

from porownaj import change

WYNIKI = Path(__file__).parent / 'wyniki'
PROFILES = ['mobile', 'desktop']

# (klucz, etykieta, jednostka) w kolejności tabeli
FIELDS = [
    ('performance', 'Wydajność', 'pkt'),
    ('accessibility', 'Dostępność', 'pkt'),
    ('best_practices', 'Dobre praktyki', 'pkt'),
    ('seo', 'SEO', 'pkt'),
    ('fcp_ms', 'FCP', 'ms'),
    ('lcp_ms', 'LCP', 'ms'),
    ('tbt_ms', 'TBT', 'ms'),
    ('cls', 'CLS', ''),
    ('si_ms', 'Speed Index', 'ms'),
    ('ttfb_ms', 'Odpowiedź serwera', 'ms'),
    ('transfer_kib', 'Pobrane dane', 'KiB'),
    ('requests', 'Żądania', ''),
    ('external_requests', 'Żądania do innych serwerów', ''),
]


def summarize_report(report):
    audits = report['audits']
    categories = report['categories']
    host = urlparse(report.get('finalDisplayedUrl') or report['finalUrl']).netloc
    urls = [item['url'] for item in audits['network-requests']['details']['items'] if item['url'].startswith('http')]

    def value(key):
        return audits[key]['numericValue']

    def score(key):
        return round(categories[key]['score'] * 100)

    return {
        'performance': score('performance'),
        'accessibility': score('accessibility'),
        'best_practices': score('best-practices'),
        'seo': score('seo'),
        'fcp_ms': value('first-contentful-paint'),
        'lcp_ms': value('largest-contentful-paint'),
        'tbt_ms': value('total-blocking-time'),
        'cls': value('cumulative-layout-shift'),
        'si_ms': value('speed-index'),
        'ttfb_ms': value('server-response-time'),
        'transfer_kib': value('total-byte-weight') / 1024,
        'requests': len(urls),
        'external_requests': sum(1 for url in urls if urlparse(url).netloc != host),
    }


def median_summary(summaries):
    return {key: statistics.median(summary[key] for summary in summaries) for key, _, _ in FIELDS}


def summarize_version(wersja, folder=WYNIKI):
    result = {'wersja': wersja}
    for profile in PROFILES:
        files = sorted((folder / 'lighthouse').glob(f'lighthouse-{wersja}-{profile}-*.report.json'))
        if not files:
            raise SystemExit(f'Brak raportów {profile} dla {wersja} w {folder / "lighthouse"}')
        reports = [json.loads(path.read_text(encoding='utf-8')) for path in files]
        result[profile] = median_summary([summarize_report(report) for report in reports])
        result[profile]['runs'] = len(files)
    return result


def label(name, unit):
    return f'{name} [{unit}]' if unit else name


def fmt(key, value):
    if value is None:
        return '–'
    if key == 'cls':
        return f'{value:.3f}'.replace('.', ',')
    return f'{value:.0f}'


def table(a, b=None):
    lines = []
    for profile in PROFILES:
        if b is None:
            lines += [f'**{profile}**: {a["wersja"]}, mediana z {a[profile]["runs"]} przebiegów', '',
                      '| Miara | Wartość |', '| --- | ---: |']
            for key, name, unit in FIELDS:
                lines.append(f'| {label(name, unit)} | {fmt(key, a[profile].get(key))} |')
        else:
            lines += [f'**{profile}**', '',
                      f'| Miara | {a["wersja"]} | {b["wersja"]} | zmiana |', '| --- | ---: | ---: | ---: |']
            for key, name, unit in FIELDS:
                old, new = a[profile].get(key), b[profile].get(key)
                lines.append(f'| {label(name, unit)} | {fmt(key, old)} | {fmt(key, new)} | {change(old, new)} |')
        lines.append('')
    return '\n'.join(lines)


def main(argv):
    sys.stdout.reconfigure(encoding='utf-8')
    if len(argv) == 2:
        summary = summarize_version(argv[1])
        out = WYNIKI / f'lighthouse-{argv[1]}.json'
        out.write_text(json.dumps(summary, ensure_ascii=False, indent=1), encoding='utf-8')
        print(table(summary))
        return 0
    if len(argv) == 3:
        def load(wersja):
            return json.loads((WYNIKI / f'lighthouse-{wersja}.json').read_text(encoding='utf-8'))
        print(table(load(argv[1]), load(argv[2])))
        return 0
    print(__doc__)
    return 1


if __name__ == '__main__':
    sys.exit(main(sys.argv))
```

- [ ] **Step 14: Uruchom testy Pythona**

Run: `python -m unittest discover -s loadtest -p "test_*.py" -v`
Expected: `Ran 10 tests … OK`

- [ ] **Step 15: Napisz `loadtest/lighthouse.ps1` i wyklucz pełne raporty z repozytorium**

`loadtest/lighthouse.ps1`:

```powershell
# Lighthouse strony menu: kilka przebiegów na telefon (mobile) i komputer (desktop), potem mediana.
# Uruchamiaj w folderze projektu (PowerShell na PC), gdy Pi nie jest obciążone:
#   .\loadtest\lighthouse.ps1 -Wersja v1
#   .\loadtest\lighthouse.ps1 -Wersja v8 -Pi 192.168.1.16
#   .\loadtest\lighthouse.ps1 -Wersja lokalnie -Url http://localhost:8080/food-hall/menus
# Wymaga Node.js (npx) i Chrome. Pełne raporty: loadtest/wyniki/lighthouse/ (poza repozytorium),
# podsumowanie: loadtest/wyniki/lighthouse-<wersja>.json (w repozytorium).
param(
    [Parameter(Mandatory)][string]$Wersja,
    [string]$Pi = '192.168.1.16',
    [string]$Url = '',
    [int]$Przebiegi = 3
)

if (-not $Url) { $Url = "http://${Pi}:8000/food-hall/menus" }
if (-not $env:CHROME_PATH) { $env:CHROME_PATH = 'C:\Program Files\Google\Chrome\Application\chrome.exe' }

$out = Join-Path $PSScriptRoot 'wyniki\lighthouse'
New-Item -ItemType Directory -Force $out | Out-Null

foreach ($profil in 'mobile', 'desktop') {
    $preset = if ($profil -eq 'desktop') { @('--preset=desktop') } else { @() }
    foreach ($n in 1..$Przebiegi) {
        $path = Join-Path $out "lighthouse-$Wersja-$profil-$n"
        Write-Host "Lighthouse $profil $n/$Przebiegi -> $path"
        npx -y lighthouse@13.9.1 $Url @preset --output=json --output=html "--output-path=$path" --chrome-flags='--headless=new' --quiet
        if ($LASTEXITCODE -ne 0) { throw "Lighthouse zakończył się błędem ($profil, przebieg $n)" }
    }
}

python (Join-Path $PSScriptRoot 'lighthouse_podsumowanie.py') $Wersja
```

`.gitignore`: dopisz na końcu:

```gitignore
# Pełne raporty Lighthouse są duże; w repozytorium zostaje podsumowanie loadtest/wyniki/lighthouse-<wersja>.json
/loadtest/wyniki/lighthouse/
```

- [ ] **Step 16: Sprawdź skrypt lokalnie, potem zmierz stan wyjściowy (v1) na Pi**

Lokalnie (PC, aplikacja na `localhost:8080`): `.\loadtest\lighthouse.ps1 -Wersja lokalnie -Url http://localhost:8080/food-hall/menus -Przebiegi 1`
Expected: 2 raporty w `loadtest/wyniki/lighthouse/` i tabela z wynikiem wydajności mobile ok. 50 pkt. Potem usuń próbę: `Remove-Item loadtest\wyniki\lighthouse\lighthouse-lokalnie-*, loadtest\wyniki\lighthouse-lokalnie.json`.

Pi (wciąż wersja v1, bez obciążenia, temperatura poniżej ok. 50 °C): `.\loadtest\lighthouse.ps1 -Wersja v1`
Expected: 6 raportów, plik `loadtest/wyniki/lighthouse-v1.json` i dwie tabele (mobile, desktop). „Żądania do innych serwerów” = 6–8 (Google Fonts, cdnjs, unpkg). Zapisz wydajność mobile, LCP mobile i dostępność: to punkt odniesienia dla kolejnych wersji.

- [ ] **Step 17: Checkpoint (commit robi autor)**

Zmiany gotowe do przeglądu. Proponowany opis commita dla autora: `Narzędzia pomiaru: Server-Timing, porównanie wersji, skrypty k6 i Lighthouse`.

---

### Task 2: Wyłączenie oszczędzania energii Wi-Fi (wersja v2)

Najpierw usuwamy szum sieci, żeby w kolejnych wersjach było widać skutki zmian po stronie serwera, a nie Wi-Fi. Kod aplikacji się nie zmienia.

**Files:**
- Create: `loadtest/pi-wifi.sh`
- Modify: `loadtest/README.md` (sekcja „Zapisz warunki testu”)

**Interfaces:**
- Consumes: `loadtest/pomiar.ps1`, `loadtest/porownaj.py` (Task 1)
- Produces: wyniki `loadtest/wyniki/ramp-v2*`

- [ ] **Step 1: Napisz `loadtest/pi-wifi.sh`**

```bash
#!/usr/bin/env bash
# Wyłącza oszczędzanie energii Wi-Fi na Raspberry Pi (power save gubi połączenia pod obciążeniem).
#   bash loadtest/pi-wifi.sh
# Działa od razu i zostaje po restarcie (NetworkManager w Raspberry Pi OS Bookworm).
set -e

echo "Przed: $(iw wlan0 get power_save)"

# Od razu, bez rozłączania SSH
sudo iw wlan0 set power_save off

# Na stałe: ustawienie połączenia Wi-Fi w NetworkManagerze (2 = wyłączone)
con=$(nmcli -t -f NAME,DEVICE connection show --active | awk -F: '$2 == "wlan0" {print $1}')
if [ -n "$con" ]; then
    sudo nmcli connection modify "$con" 802-11-wireless.powersave 2
    echo "Połączenie \"$con\": powersave=2 (zostanie po restarcie)"
fi

echo "Po: $(iw wlan0 get power_save)"
```

- [ ] **Step 2: Uruchom na Pi i sprawdź**

Run (Pi): `cd ~/foodhall && git pull && bash loadtest/pi-wifi.sh`
Expected: `Przed: Power save: on`, potem `Po: Power save: off`. Jeśli już przed zmianą było `off`, zanotuj to: wtedy power save nie jest przyczyną błędów.

- [ ] **Step 3: Test smoke**

Run (PC): `.\loadtest\pomiar.ps1 -Test smoke -Wersja v2`
Expected: na końcu wszystkie progi ✓, `orders_failed` = 0.

- [ ] **Step 4: Test ramp z monitorem Pi**

1. Pi (osobne okno SSH): `cd ~/foodhall && bash loadtest/pi-monitor.sh loadtest/wyniki/ramp-v2.csv`
2. PC: `.\loadtest\pomiar.ps1 -Test ramp -Wersja v2`
3. Pi: `Ctrl+C` w oknie monitora. PC: `scp joszko@192.168.1.16:~/foodhall/loadtest/wyniki/ramp-v2.csv loadtest/wyniki/`
4. PC: `python loadtest/analiza.py loadtest/wyniki/ramp-v2`
5. PC: `python loadtest/porownaj.py loadtest/wyniki/ramp-v1 loadtest/wyniki/ramp-v2`

Expected: kolumna „Błędy [%]” przy 10–50 klientach spada wyraźnie poniżej wartości z v1 (0,83 / 1,21 / 1,77%). Przepustowość i CPU zostają podobne, bo PHP się nie zmienił. Jeśli błędy zostają na poziomie v1, zanotuj to: przyczyną jest wtedy prawdopodobnie `php artisan serve` (sprawdzi to Task 3).

- [ ] **Step 5: Sprawdź spójność zamówień i posprzątaj**

```bash
docker compose exec db mysql -ufoodhall -pfoodhall foodhall -e "select count(*) from orders where email like 'k6-%' and status_id > 0"
docker compose exec app sh -c 'rm -f storage/framework/sessions/*'
docker compose restart app
vcgencmd measure_temp
```

Expected: liczba zamówień = poprzednia liczba z bazy + `orders_ok` z ramp-v2 i smoke-v2. Przed następnym testem temperatura poniżej ok. 50 °C.

- [ ] **Step 6: Zanotuj warunki w `loadtest/README.md`**

W sekcji „Zapisz warunki testu (do raportu)” dopisz linię:

```markdown
Od wersji v2 na Pi jest wyłączone oszczędzanie energii Wi-Fi (`bash loadtest/pi-wifi.sh`). Sprawdzenie: `iw wlan0 get power_save` → `off`.
```

- [ ] **Step 7: Lighthouse (Pi bez obciążenia, po ostygnięciu)**

Run (PC): `.\loadtest\lighthouse.ps1 -Wersja v2`, potem `python loadtest/lighthouse_podsumowanie.py v1 v2`
Expected: frontend się nie zmienił, więc wyniki są blisko v1 (różnice rzędu kilku punktów to rozrzut pomiaru). To pokazuje, jak duży jest naturalny rozrzut Lighthouse.

- [ ] **Step 8: Checkpoint (commit robi autor)**

Proponowany opis: `v2: wyłączenie oszczędzania energii Wi-Fi na Pi + wyniki ramp-v2 i Lighthouse`.

---

### Task 3: nginx + PHP-FPM i dostrojony OPcache (wersja v3)

Zamiast wbudowanego serwera PHP z 4 procesami: nginx przyjmuje połączenia i serwuje pliki z `public/`, a PHP-FPM ma 8 procesów i OPcache ustawiony pod Laravela. Tryb aplikacji (`APP_DEBUG`, sesje) się nie zmienia, żeby zmierzyć sam serwer.

**Files:**
- Modify: `Dockerfile` (cały plik)
- Create: `docker/php/php.ini`
- Create: `docker/php/www.conf`
- Create: `docker/nginx/default.conf`
- Modify: `compose.yaml` (cały plik)
- Modify: `loadtest/pi-setup.sh`
- Modify: `loadtest/README.md` (sekcja „Później”)

**Interfaces:**
- Consumes: `.nginx.conf` z repozytorium (reguły TastyIgniter dla `/storage`, plików z kropką), dołączany jako `/etc/nginx/tastyigniter.conf`
- Produces: usługa `web` (nginx) na porcie 8000 → `app:9000` (PHP-FPM). Zmienne `FPM_MAX_CHILDREN` (domyślnie 8) i `PHP_OPCACHE_VALIDATE_TIMESTAMPS` (domyślnie 1) czytane z `.env` przez Compose.

- [ ] **Step 1: Zastąp `Dockerfile`**

```dockerfile
FROM php:8.3-fpm

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# redis instalujemy już teraz (użyje go wersja v6), żeby nie kompilować obrazu na Pi drugi raz
RUN install-php-extensions pdo_mysql intl zip gd exif bcmath opcache redis

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-foodhall.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

WORKDIR /app

ENV COMPOSER_ALLOW_SUPERUSER=1
# Kontener działa jako zwykły użytkownik (compose.yaml), więc composer potrzebuje zapisywalnego katalogu
ENV COMPOSER_HOME=/tmp/composer
# Domyślne wartości; nadpisuje je compose.yaml (z .env)
ENV FPM_MAX_CHILDREN=8
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=1

# CMD z obrazu bazowego: php-fpm
```

- [ ] **Step 2: Utwórz `docker/php/php.ini`**

```ini
; Ustawienia PHP dla Food Hall (PHP-FPM).

; OPcache: skompilowany kod PHP zostaje w pamięci między żądaniami
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=30000
; 1 = PHP sprawdza, czy pliki się zmieniły (wygodne przy pracy nad kodem).
; 0 = nie sprawdza (szybciej, ale po zmianie kodu trzeba zrestartować kontener app). Ustawiane w .env.
opcache.validate_timestamps=${PHP_OPCACHE_VALIDATE_TIMESTAMPS}
opcache.revalidate_freq=2

; Laravel i TastyIgniter ładują tysiące plików: pamięć podręczna ścieżek oszczędza wywołania systemowe
realpath_cache_size=4096K
realpath_cache_ttl=600

memory_limit=256M
expose_php=Off
```

- [ ] **Step 3: Utwórz `docker/php/www.conf`**

```ini
; Pula PHP-FPM. Proces główny działa jako użytkownik z compose.yaml (user: 1000:1000),
; więc pliki w storage/ mają tego samego właściciela co na Pi.
[www]
listen = 9000

; Stała liczba procesów: Pi 5 ma 4 rdzenie, część czasu procesy czekają na MySQL, więc 2 procesy na rdzeń.
; Do eksperymentów zmieniaj FPM_MAX_CHILDREN w .env (np. 6, 8, 12) i zrestartuj kontener app.
pm = static
pm.max_children = ${FPM_MAX_CHILDREN}
pm.max_requests = 1000

request_terminate_timeout = 60s
catch_workers_output = yes
decorate_workers_output = no
clear_env = no
```

- [ ] **Step 4: Utwórz `docker/nginx/default.conf`**

```nginx
# nginx przed PHP-FPM: przyjmuje połączenia, pliki z public/ wysyła sam, resztę przekazuje do PHP.
server {
    listen 80 default_server;
    server_name _;
    root /app/public;
    index index.php;
    client_max_body_size 16m;

    # Strona menu ma ok. 240 KB: większe bufory, żeby nginx nie zapisywał odpowiedzi PHP na dysk
    fastcgi_buffer_size 32k;
    fastcgi_buffers 64 16k;

    # Reguły TastyIgniter z repozytorium (.nginx.conf): /storage, pliki z kropką
    include /etc/nginx/tastyigniter.conf;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass app:9000;
        fastcgi_split_path_info ^(.+\.php)(/.*)$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        internal;
    }

    # Żadnych innych plików .php z public/
    location ~ \.php$ {
        return 404;
    }
}
```

- [ ] **Step 5: Zastąp `compose.yaml`**

```yaml
services:
  # nginx: port 8000 jak w v1, więc adres testu (BASE_URL) się nie zmienia
  web:
    image: nginx:1.27-alpine
    ports:
      - "8000:80"
    volumes:
      - .:/app:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
      - ./.nginx.conf:/etc/nginx/tastyigniter.conf:ro
    depends_on:
      - app

  # PHP-FPM
  app:
    build: .
    # Ten sam użytkownik co właściciel plików na Pi (pierwszy użytkownik systemu = 1000)
    user: "1000:1000"
    environment:
      FPM_MAX_CHILDREN: ${FPM_MAX_CHILDREN:-8}
      PHP_OPCACHE_VALIDATE_TIMESTAMPS: ${PHP_OPCACHE_VALIDATE_TIMESTAMPS:-1}
    volumes:
      - .:/app
      - vendor:/app/vendor
    depends_on:
      db:
        condition: service_healthy

  db:
    image: mysql:8.4
    environment:
      MYSQL_DATABASE: foodhall
      MYSQL_USER: foodhall
      MYSQL_PASSWORD: foodhall
      MYSQL_ROOT_PASSWORD: root
    volumes:
      - db:/var/lib/mysql
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "127.0.0.1", "-uroot", "-proot"]
      interval: 5s
      retries: 20

volumes:
  vendor:
  db:
```

Lokalnie na PC zaktualizuj też `compose.override.yaml` (poza repozytorium). Port publikuje teraz nginx, a nie `app`:

```yaml
# Tylko na tym PC (wykluczone w .git/info/exclude): port 8000 zajmuje inny projekt, więc Food Hall działa na 8080.
services:
  web:
    ports: !override
      - "8080:80"
```

Sprawdzenie (PC): `docker compose config --format json | python -c "import json,sys; s=json.load(sys.stdin)['services']; print(s['web']['ports'], s['app'].get('ports'))"`
Expected: `[{… 'target': 80, 'published': '8080' …}] None`

- [ ] **Step 6: Uzupełnij `loadtest/pi-setup.sh`**

Po linii `docker compose up -d --wait db` wstaw:

```bash
# Do wersji v1 kontener działał jako root. Teraz PHP działa jako użytkownik 1000,
# więc oddajemy mu pliki, które root zostawił w vendor/ i storage/ (przy kolejnych uruchomieniach nic się nie zmienia).
docker compose run --rm --user root app chown -R 1000:1000 /app/vendor /app/storage /app/bootstrap/cache
```

Na końcu skryptu zamień `docker compose up -d` na:

```bash
docker compose up -d --build
```

- [ ] **Step 7: Zaktualizuj `loadtest/README.md`, sekcja „Później”**

Zamień linię o nowej wersji z GitHuba na:

```markdown
- Nowa wersja z GitHuba: `cd ~/foodhall && git pull && docker compose up -d --build && docker compose restart app`
- Liczba procesów PHP: `FPM_MAX_CHILDREN=8` w `.env`, potem `docker compose up -d app` (wartość domyślna to 8).
```

Na początku pliku zamień zdanie „Wersja na Pi jest **taka sama jak na PC** (serwer `php artisan serve`, tryb debug, sesje w plikach).” na:

```markdown
Od wersji v3 aplikacja działa za nginx z PHP-FPM (`compose.yaml`: usługi `web`, `app`, `db`).
```

- [ ] **Step 8: Uruchom na Pi i sprawdź, że wszystko działa**

```bash
cd ~/foodhall && git pull
id -u                       # musi być 1000, inaczej zmień "user:" w compose.yaml i w pi-setup.sh
docker compose down
bash loadtest/pi-setup.sh
docker compose ps           # web, app, db: running
docker compose exec app php -i | grep -E '^opcache.enable =>|^opcache.validate_timestamps|^realpath_cache_size'
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/food-hall/menus
```

Expected:

- `docker compose ps` pokazuje 3 usługi,
- `opcache.enable => On`, `opcache.validate_timestamps => On`, `realpath_cache_size => 4096K`,
- curl zwraca `200`.

Potem w przeglądarce na PC złóż ręcznie jedno zamówienie (`http://192.168.1.16:8000`) i otwórz panel `/admin`.

- [ ] **Step 9: Test smoke i ramp**

1. PC: `.\loadtest\pomiar.ps1 -Test smoke -Wersja v3`. Expected: wszystkie progi ✓.
2. Pi: `bash loadtest/pi-monitor.sh loadtest/wyniki/ramp-v3.csv`
3. PC: `.\loadtest\pomiar.ps1 -Test ramp -Wersja v3`
4. Pi: `Ctrl+C`. PC: `scp joszko@192.168.1.16:~/foodhall/loadtest/wyniki/ramp-v3.csv loadtest/wyniki/`
5. PC: `python loadtest/analiza.py loadtest/wyniki/ramp-v3`
6. PC: `python loadtest/porownaj.py loadtest/wyniki/ramp-v2 loadtest/wyniki/ramp-v3`

`pi-monitor.sh` szuka kontenerów po nazwach `-app-` i `-db-`. Nginx (`-web-`) nie ma osobnej kolumny, ale wlicza się do CPU całego Pi.

Expected: wyższa przepustowość przy 100–200 klientach niż w v2 (więcej procesów PHP) i mniej błędów połączeń. CPU blisko 100% przy 100+ klientach to nadal normalne: PHP wciąż robi tę samą pracę.

- [ ] **Step 10: Spójność zamówień i sprzątanie**

```bash
docker compose exec db mysql -ufoodhall -pfoodhall foodhall -e "select count(*) from orders where email like 'k6-%' and status_id > 0"
docker compose exec app sh -c 'rm -f storage/framework/sessions/*'
docker compose restart app
vcgencmd measure_temp
```

Expected: liczba zamówień = poprzednia + `orders_ok` z smoke-v3 i ramp-v3.

- [ ] **Step 11: Lighthouse (Pi bez obciążenia, po ostygnięciu)**

Run (PC): `.\loadtest\lighthouse.ps1 -Wersja v3`, potem `python loadtest/lighthouse_podsumowanie.py v2 v3`
Expected: niższa „Odpowiedź serwera”, bo żądania nie czekają w kolejce 4 procesów. Reszta (rozmiar, liczba żądań) bez zmian.

- [ ] **Step 12: Checkpoint (commit robi autor)**

Proponowany opis: `v3: nginx + PHP-FPM zamiast php artisan serve, dostrojony OPcache`.

---

### Task 4: Pliki CSS/JS bez PHP, kompresja i cache w przeglądarce (wersja v4)

`/_assets/app.css`, `/_assets/app.js` i `livewire.min.js` to 58% żądań. Po tej zmianie PHP generuje każdy z tych plików raz (po zmianie plików motywu), a potem odpowiada już nginx. Odpowiedzi tekstowe są kompresowane gzipem.

**Files:**
- Modify: `docker/nginx/default.conf`
- Modify: `compose.yaml` (usługa `web`: wolumen na cache nginx)
- Modify: `loadtest/pi-setup.sh` (publikacja zasobów Livewire)
- Create: `loadtest/sprawdz-assets.sh`

**Interfaces:**
- Consumes: usługa `web` i `app` z Task 3
- Produces: nagłówki `X-Cache: MISS|HIT` i `Cache-Control: public, max-age=31536000, immutable` na `/_assets/*`; `livewire.min.js` serwowany z `public/vendor/livewire/`

- [ ] **Step 1: Napisz skrypt sprawdzający (test tej zmiany)**

`loadtest/sprawdz-assets.sh`:

```bash
#!/usr/bin/env bash
# Pokazuje nagłówki strony menu i jej plików CSS/JS: kompresję, cache nginx (X-Cache), Cache-Control.
#   bash loadtest/sprawdz-assets.sh http://192.168.1.16:8000
base="${1:-http://localhost:8000}"
show() { grep -iE '^(HTTP/|x-cache|content-encoding|cache-control|content-type)' | tr -d '\r'; }

echo "== /food-hall/menus"
curl -s -o /dev/null -D - -H 'Accept-Encoding: gzip' "$base/food-hall/menus" | show

curl -s "$base/food-hall/menus" \
  | grep -oE '(src|href)="[^"]*/(_assets|livewire)/[^"]+"' \
  | sed -E 's/^(src|href)="//; s/"$//; s/&amp;/\&/g; s#^https?://[^/]+##' \
  | sort -u \
  | while read -r path; do
      echo "== $path"
      curl -s -o /dev/null -D - -H 'Accept-Encoding: gzip' "$base$path" | show
    done
```

- [ ] **Step 2: Uruchom i zapisz stan przed zmianą**

Run (PC, Git Bash): `bash loadtest/sprawdz-assets.sh http://192.168.1.16:8000`
Expected (v3):

- 3 pliki: `/_assets/app.css?v=…`, `/_assets/app.js?v=…`, `/livewire/livewire.min.js?id=…`,
- brak `Content-Encoding: gzip` i brak `X-Cache`,
- `Cache-Control` bez `max-age`.

- [ ] **Step 3: Dodaj cache i kompresję w `docker/nginx/default.conf`**

Na samej górze pliku, przed `server {`, dodaj:

```nginx
# Cache gotowych plików CSS/JS z TastyIgniter (/_assets). Adres zawiera wersję (?v=<hash>-<czas zmiany>),
# więc po zmianie plików motywu zmienia się też adres, a stary wpis po prostu wygasa.
fastcgi_cache_path /var/cache/nginx/assets levels=1:2 keys_zone=assets:10m max_size=200m inactive=7d use_temp_path=off;
```

Wewnątrz `server { … }`, po `fastcgi_buffers 64 16k;`, dodaj:

```nginx
    # Kompresja odpowiedzi tekstowych (HTML jest kompresowany zawsze, gdy gzip jest włączony)
    gzip on;
    gzip_comp_level 4;
    gzip_min_length 1024;
    gzip_vary on;
    gzip_proxied any;
    gzip_types text/css application/javascript text/javascript application/json image/svg+xml text/plain;

    # Połączone CSS/JS motywu: PHP generuje plik raz, potem odpowiada nginx z cache
    location ^~ /_assets/ {
        fastcgi_pass app:9000;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;

        fastcgi_cache assets;
        fastcgi_cache_key $request_uri;
        fastcgi_cache_valid 200 7d;
        # Przy jednoczesnym starcie wielu klientów do PHP idzie tylko jedno żądanie na plik
        fastcgi_cache_lock on;
        fastcgi_cache_use_stale updating error timeout;
        # Laravel dokleja ciasteczko sesji i krótki Cache-Control; dla plików wersjonowanych są zbędne
        fastcgi_ignore_headers Cache-Control Expires Set-Cookie;
        fastcgi_hide_header Set-Cookie;
        fastcgi_hide_header Cache-Control;

        add_header Cache-Control "public, max-age=31536000, immutable";
        add_header X-Cache $upstream_cache_status always;
    }

    # Opublikowany skrypt Livewire (adres z ?id=<hash> zmienia się z wersją Livewire)
    location ^~ /vendor/livewire/ {
        try_files $uri =404;
        add_header Cache-Control "public, max-age=31536000, immutable";
    }

    # Pozostałe pliki statyczne z public/ (obrazki, czcionki, CSS/JS rozszerzeń)
    location ~* \.(?:css|js|mjs|png|jpe?g|gif|svg|webp|ico|woff2?|ttf)$ {
        try_files $uri /index.php?$query_string;
        add_header Cache-Control "public, max-age=604800";
    }
```

- [ ] **Step 4: Wolumen na cache nginx w `compose.yaml`**

W usłudze `web` dopisz do `volumes:`:

```yaml
      - nginx-cache:/var/cache/nginx
```

W sekcji `volumes:` na dole pliku dopisz:

```yaml
  nginx-cache:
```

- [ ] **Step 5: Publikacja zasobów Livewire w `loadtest/pi-setup.sh`**

Po linii `run php artisan storage:link --force` dodaj:

```bash
# livewire.min.js jako zwykły plik w public/vendor/livewire (serwuje go nginx, nie PHP)
run php artisan livewire:publish --assets
```

- [ ] **Step 6: Wdróż na Pi i uruchom skrypt sprawdzający dwa razy**

Pi: `cd ~/foodhall && git pull && bash loadtest/pi-setup.sh`

PC: uruchom `bash loadtest/sprawdz-assets.sh http://192.168.1.16:8000` dwa razy.

Expected w drugim przebiegu:

- strona menu: `Content-Encoding: gzip`,
- `/_assets/app.css?v=…` i `/_assets/app.js?v=…`: `X-Cache: HIT`, `Cache-Control: public, max-age=31536000, immutable`, `Content-Encoding: gzip`,
- trzeci plik ma adres `/vendor/livewire/livewire.min.js?id=…` z `Cache-Control: public, max-age=31536000, immutable` i `Content-Encoding: gzip`.

Potem w przeglądarce sprawdź, że wygląd się nie zmienił, koszyk działa (Livewire) i da się złożyć zamówienie.

- [ ] **Step 7: Test smoke i ramp**

1. PC: `.\loadtest\pomiar.ps1 -Test smoke -Wersja v4`. Expected: wszystkie progi ✓. Regex k6 (`/(?:_assets|livewire)/`) obejmuje też `/vendor/livewire/`, więc k6 dalej pobiera 3 pliki na wejście.
2. Pi: `bash loadtest/pi-monitor.sh loadtest/wyniki/ramp-v4.csv`
3. PC: `.\loadtest\pomiar.ps1 -Test ramp -Wersja v4`
4. Pi: `Ctrl+C`. PC: `scp joszko@192.168.1.16:~/foodhall/loadtest/wyniki/ramp-v4.csv loadtest/wyniki/`
5. PC: `python loadtest/analiza.py loadtest/wyniki/ramp-v4`
6. PC: `python loadtest/porownaj.py loadtest/wyniki/ramp-v3 loadtest/wyniki/ramp-v4`

Expected: przy tej samej liczbie klientów wyraźnie niższe CPU, a przy 100–200 klientach znacznie niższe p95 i wyższa przepustowość. Ruch sieciowy (kolumna „Sieć” w raporcie) spada kilkukrotnie dzięki gzipowi.

- [ ] **Step 8: Spójność zamówień i sprzątanie**

```bash
docker compose exec db mysql -ufoodhall -pfoodhall foodhall -e "select count(*) from orders where email like 'k6-%' and status_id > 0"
docker compose exec app sh -c 'rm -f storage/framework/sessions/*'
docker compose restart app
vcgencmd measure_temp
```

Expected: liczba zamówień = poprzednia + `orders_ok` z smoke-v4 i ramp-v4. Cache nginx zostaje między testami: to stan docelowy, a pierwsze żądanie i tak wypełnia go w ułamku sekundy.

- [ ] **Step 9: Lighthouse (Pi bez obciążenia, po ostygnięciu)**

Run (PC): `.\loadtest\lighthouse.ps1 -Wersja v4`, potem `python loadtest/lighthouse_podsumowanie.py v3 v4`
Expected:

- „Pobrane dane” spadają ponad dwukrotnie, z ok. 1 800 KiB do ok. 700 KiB. HTML, CSS i JS kurczą się z gzipem kilkukrotnie, a czcionki z Google i cdnjs (ok. 300 KiB, już skompresowane) zostają do Taska 8,
- wyraźnie niższe FCP i LCP na telefonie i wyższa wydajność mobile,
- w raporcie HTML (`loadtest/wyniki/lighthouse/lighthouse-v4-mobile-1.report.html`) audyty „Use efficient cache lifetimes” i kompresja w „Document request latency” nie wskazują już `/_assets/*`.

- [ ] **Step 10: Checkpoint (commit robi autor)**

Proponowany opis: `v4: CSS/JS z cache nginx, opublikowany Livewire, gzip`.

---

### Task 5: Tryb produkcyjny Laravela (wersja v5)

`APP_DEBUG=false`, konfiguracja, trasy, zdarzenia i widoki w cache, autoloader bez pakietów deweloperskich, OPcache bez sprawdzania plików.

**Files:**
- Modify: `loadtest/pi-setup.sh`
- Modify: `loadtest/README.md` (sekcja „Później”)
- Pi (bez repozytorium): `~/foodhall/.env`

**Interfaces:**
- Consumes: `PHP_OPCACHE_VALIDATE_TIMESTAMPS` z Task 3 (`compose.yaml` → `php.ini`)
- Produces: po każdej zmianie `.env` lub kodu na Pi trzeba uruchomić `php artisan optimize` i zrestartować `app` (opisane w README)

- [ ] **Step 1: Zmiany w `loadtest/pi-setup.sh`**

Zamień `run composer install --no-interaction` na:

```bash
# Na Pi bez pakietów deweloperskich (phpunit itd.), z zoptymalizowanym autoloaderem. Testy uruchamiamy na PC.
run composer install --no-interaction --no-dev --optimize-autoloader
```

Przed końcowym `docker compose up -d --build` dodaj:

```bash
# Tryb produkcyjny: konfiguracja, trasy, zdarzenia i widoki w cache
run php artisan optimize
```

- [ ] **Step 2: Przestaw `.env` na Pi w tryb produkcyjny**

```bash
cd ~/foodhall && git pull
sed -i 's/^APP_ENV=.*/APP_ENV=production/; s/^APP_DEBUG=.*/APP_DEBUG=false/' .env
grep -q '^PHP_OPCACHE_VALIDATE_TIMESTAMPS=' .env || echo 'PHP_OPCACHE_VALIDATE_TIMESTAMPS=0' >> .env
grep -E '^(APP_ENV|APP_DEBUG|PHP_OPCACHE_VALIDATE_TIMESTAMPS|PERF_TIMING)=' .env
```

Expected: `APP_ENV=production`, `APP_DEBUG=false`, `PHP_OPCACHE_VALIDATE_TIMESTAMPS=0`, `PERF_TIMING=false`.

- [ ] **Step 3: Wdróż i sprawdź `optimize`**

Run (Pi): `bash loadtest/pi-setup.sh`
Expected: w wyjściu `php artisan optimize` linie `config … DONE`, `events … DONE`, `routes … DONE`, `views … DONE`.

**Jeśli `routes` albo `views` kończy się błędem** (np. trasa TastyIgniter, której nie da się zserializować), zamień w `pi-setup.sh` linię `run php artisan optimize` na:

```bash
run php artisan optimize:clear
run php artisan config:cache
run php artisan event:cache
```

Zanotuj w `loadtest/README.md`, której części nie dało się zcache'ować i dlaczego (komunikat błędu).

Sprawdzenie:

```bash
docker compose exec app php -i | grep '^opcache.validate_timestamps'
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/food-hall/menus
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/admin/login
```

Expected: `opcache.validate_timestamps => Off`, a oba adresy zwracają `200`. W przeglądarce złóż ręcznie jedno zamówienie i zaloguj się do panelu.

- [ ] **Step 4: Server-Timing po zmianie**

Na Pi ustaw `PERF_TIMING=true` w `.env`, potem `docker compose run --rm app php artisan optimize && docker compose restart app`. Konfiguracja jest teraz w cache, więc bez `optimize` zmiana `.env` nie zadziała.

Na PC:

```bash
for i in 1 2 3 4 5; do curl -s -o /dev/null -D - http://192.168.1.16:8000/food-hall/menus | grep -i '^server-timing'; done
```

Expected: mediana `app;dur` niższa niż w pomiarze v1 z Task 1, a liczba zapytań podobna. Na koniec wróć do `PERF_TIMING=false`, potem `optimize` i restart `app`.

- [ ] **Step 5: Test smoke i ramp**

1. PC: `.\loadtest\pomiar.ps1 -Test smoke -Wersja v5`. Expected: wszystkie progi ✓.
2. Pi: `bash loadtest/pi-monitor.sh loadtest/wyniki/ramp-v5.csv`
3. PC: `.\loadtest\pomiar.ps1 -Test ramp -Wersja v5`
4. Pi: `Ctrl+C`. PC: `scp joszko@192.168.1.16:~/foodhall/loadtest/wyniki/ramp-v5.csv loadtest/wyniki/`
5. PC: `python loadtest/analiza.py loadtest/wyniki/ramp-v5`
6. PC: `python loadtest/porownaj.py loadtest/wyniki/ramp-v4 loadtest/wyniki/ramp-v5`

Expected: niższe p95 strony menu i niższe CPU przy tej samej liczbie klientów niż w v4.

- [ ] **Step 6: Spójność zamówień i sprzątanie**

```bash
docker compose exec db mysql -ufoodhall -pfoodhall foodhall -e "select count(*) from orders where email like 'k6-%' and status_id > 0"
docker compose exec app sh -c 'rm -f storage/framework/sessions/*'
docker compose restart app
vcgencmd measure_temp
```

- [ ] **Step 7: `loadtest/README.md`, sekcja „Później”**

Zamień linię o nowej wersji z GitHuba na:

```markdown
- Nowa wersja z GitHuba: `cd ~/foodhall && git pull && bash loadtest/pi-setup.sh`
  (tryb produkcyjny: cache konfiguracji i tras trzeba odświeżyć, a OPcache nie widzi zmian w plikach bez restartu `app`).
- Zmiana w `.env`: `docker compose run --rm app php artisan optimize && docker compose restart app`.
```

- [ ] **Step 8: Lighthouse (Pi bez obciążenia, po ostygnięciu)**

Run (PC): `.\loadtest\lighthouse.ps1 -Wersja v5`, potem `python loadtest/lighthouse_podsumowanie.py v4 v5`
Expected:

- strona ładuje `livewire.min.js` zamiast `livewire.js` (Livewire przy `APP_DEBUG=false` serwuje wersję zminifikowaną), więc audyt „Minify JavaScript” przechodzi,
- mniejsze „Pobrane dane”,
- niższa „Odpowiedź serwera”.

- [ ] **Step 9: Checkpoint (commit robi autor)**

Proponowany opis: `v5: tryb produkcyjny (optimize, bez dev, OPcache bez sprawdzania plików)`.

---

### Task 6: Redis na sesje i cache (wersja v6)

Każde żądanie czyta i zapisuje plik sesji, a cache TastyIgniter (ustawienia, combiner) to pliki na dysku. Do tego loteria GC sesji co ~50 żądań przegląda tysiące plików. Redis trzyma to w pamięci.

**Files:**
- Modify: `compose.yaml` (usługa `redis`, zależność `app`)
- Modify: `loadtest/README.md` (sprzątanie sesji między testami)
- Pi (bez repozytorium): `~/foodhall/.env`

**Interfaces:**
- Consumes: rozszerzenie `redis` w obrazie (Task 3, `Dockerfile`), połączenia `default` (sesje, baza 0) i `cache` (cache, baza 1) z `config/database.php`
- Produces: usługa `redis` w sieci Compose pod nazwą `redis:6379`

- [ ] **Step 1: Sprawdź połączenie `cache` w konfiguracji Redis**

Run (PC): `grep -n "'cache' => \[" -A8 config/database.php`
Expected: blok `'cache'` z `'database' => env('REDIS_CACHE_DB', '1')`. Dzięki temu `Cache::flush()` (np. w `FoodHallSeeder`) czyści tylko bazę 1, a sesje w bazie 0 zostają. Jeśli bloku nie ma, dodaj go w `'redis' => [...]` za blokiem `'default'`:

```php
        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],
```

- [ ] **Step 2: Dodaj usługę `redis` w `compose.yaml`**

Po usłudze `db` dodaj:

```yaml
  # Sesje (baza 0) i cache (baza 1). Zapis na dysk co jakiś czas (domyślne "save" Redisa), żeby restart nie gubił koszyków.
  redis:
    image: redis:7-alpine
    volumes:
      - redis:/data
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 5s
      retries: 20
```

W usłudze `app` rozszerz `depends_on`:

```yaml
    depends_on:
      db:
        condition: service_healthy
      redis:
        condition: service_healthy
```

W sekcji `volumes:` na dole dopisz:

```yaml
  redis:
```

- [ ] **Step 3: Przestaw `.env` na Pi i wdróż**

```bash
cd ~/foodhall && git pull
sed -i 's/^CACHE_DRIVER=.*/CACHE_DRIVER=redis/; s/^SESSION_DRIVER=.*/SESSION_DRIVER=redis/; s/^REDIS_HOST=.*/REDIS_HOST=redis/' .env
grep -q '^REDIS_CLIENT=' .env || echo 'REDIS_CLIENT=phpredis' >> .env
grep -E '^(CACHE_DRIVER|SESSION_DRIVER|REDIS_HOST|REDIS_CLIENT)=' .env
bash loadtest/pi-setup.sh
```

Expected: `CACHE_DRIVER=redis`, `SESSION_DRIVER=redis`, `REDIS_HOST=redis`, `REDIS_CLIENT=phpredis`. Skrypt kończy się bez błędów, bo `optimize` cache'uje już nową konfigurację.

- [ ] **Step 4: Sprawdź, że sesje trafiają do Redisa, a nie do plików**

```bash
ls storage/framework/sessions | wc -l > /tmp/przed
for i in 1 2 3; do curl -s -o /dev/null http://localhost:8000/food-hall/menus; done
ls storage/framework/sessions | wc -l
cat /tmp/przed
docker compose exec redis redis-cli -n 0 dbsize
docker compose exec redis redis-cli -n 1 dbsize
```

Expected: liczba plików sesji się nie zmienia, `dbsize` w bazie 0 to co najmniej 3 (trzy nowe sesje), w bazie 1 jest więcej niż 0 (cache TastyIgniter). W przeglądarce: dodaj danie do koszyka, odśwież stronę. Koszyk zostaje, a zamówienie da się złożyć.

- [ ] **Step 5: Zaktualizuj sprzątanie w `loadtest/README.md`**

W „Przed następnym testem” zamień polecenie `rm -f storage/framework/sessions/*` na:

```markdown
docker compose exec redis redis-cli -n 0 flushdb   # sesje testowe (od v6 sesje są w Redisie, baza 0)
```

- [ ] **Step 6: Test smoke i ramp**

1. PC: `.\loadtest\pomiar.ps1 -Test smoke -Wersja v6`. Expected: wszystkie progi ✓.
2. Pi: `bash loadtest/pi-monitor.sh loadtest/wyniki/ramp-v6.csv`
3. PC: `.\loadtest\pomiar.ps1 -Test ramp -Wersja v6`
4. Pi: `Ctrl+C`. PC: `scp joszko@192.168.1.16:~/foodhall/loadtest/wyniki/ramp-v6.csv loadtest/wyniki/`
5. PC: `python loadtest/analiza.py loadtest/wyniki/ramp-v6`
6. PC: `python loadtest/porownaj.py loadtest/wyniki/ramp-v5 loadtest/wyniki/ramp-v6`

Expected: niższe p95 przy 50–200 klientach i niższe CPU niż w v5. Mniejsze rozrzuty, bo zniknęła loteria GC plików sesji.

- [ ] **Step 7: Spójność zamówień i sprzątanie**

```bash
docker compose exec db mysql -ufoodhall -pfoodhall foodhall -e "select count(*) from orders where email like 'k6-%' and status_id > 0"
docker compose exec redis redis-cli -n 0 flushdb
docker compose restart app
vcgencmd measure_temp
```

- [ ] **Step 8: Lighthouse (Pi bez obciążenia, po ostygnięciu)**

Run (PC): `.\loadtest\lighthouse.ps1 -Wersja v6`, potem `python loadtest/lighthouse_podsumowanie.py v5 v6`
Expected: „Odpowiedź serwera” taka sama albo niższa niż w v5. Reszta bez zmian (frontend ten sam).

- [ ] **Step 9: Checkpoint (commit robi autor)**

Proponowany opis: `v6: Redis na sesje i cache`.

---

### Task 7: Cache menu, restauracji i koszyk bez N+1 (wersja v7)

Menu (80 dań, ok. 240 KB HTML) budujemy raz i trzymamy gotowy HTML w cache. Każda zmiana dania, kategorii, pory posiłku, promocji, składnika albo zdjęcia od razu unieważnia ten cache (numer wersji). TTL 5 minut obsługuje rzeczy zależne od godziny (dostępność w porach posiłków, koniec promocji). Lista restauracji też idzie do cache, a koszyk ładuje dania jednym zapytaniem.

**Files:**
- Create: `app/Support/MenuCache.php`
- Modify: `app/FoodHall.php`
- Modify: `app/Providers/AppServiceProvider.php` (metoda `boot()`)
- Create: `resources/views/foodhall/includes/menu/grouped-content.blade.php` (obecna treść `grouped.blade.php` bez zmian)
- Modify: `resources/views/foodhall/includes/menu/grouped.blade.php` (cała treść)
- Modify: `resources/views/foodhall/includes/cartbox/items.blade.php:6`
- Create: `tests/Feature/MenuCacheTest.php`
- Create: `tests/Feature/FoodHallTest.php`
- Create: `tests/Feature/MenuPageCacheTest.php`

**Interfaces:**
- Consumes: `RequestProfiler`/`Server-Timing` (Task 1) do pomiaru przed/po; Redis jako cache (Task 6)
- Produces: `App\Support\MenuCache::TTL` (int, 300), `version(): int`, `key(string $name, array $context = []): string`, `remember(string $name, array $context, Closure $callback): mixed`, `flush(): void`
- Produces: `App\FoodHall::groupCartByRestaurant(Collection $cartItems): Collection` (klucz = nazwa restauracji albo `''`, wartość = kolekcja pozycji koszyka); `FoodHall::restaurants()` z tą samą sygnaturą co dziś

- [ ] **Step 1: Zmierz menu przed zmianą (Server-Timing)**

Na Pi ustaw `PERF_TIMING=true` w `.env`, potem `docker compose run --rm app php artisan optimize && docker compose restart app`. Na PC:

```bash
for i in 1 2 3 4 5; do curl -s -o /dev/null -D - http://192.168.1.16:8000/food-hall/menus | grep -i '^server-timing'; done
```

Zapisz medianę `app`, `db` i liczbę zapytań (stan v6).

- [ ] **Step 2: Napisz testy `MenuCache`**

`tests/Feature/MenuCacheTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Support\MenuCache;
use Igniter\Cart\Models\Menu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MenuCacheTest extends TestCase
{
    use DatabaseTransactions;

    public function test_remember_runs_callback_once_until_flush(): void
    {
        $calls = 0;
        $callback = function() use (&$calls) {
            $calls++;

            return 'html';
        };

        $this->assertSame('html', MenuCache::remember('test', [], $callback));
        $this->assertSame('html', MenuCache::remember('test', [], $callback));
        $this->assertSame(1, $calls);

        MenuCache::flush();
        MenuCache::remember('test', [], $callback);
        $this->assertSame(2, $calls);
    }

    public function test_key_depends_on_context_and_locale(): void
    {
        $this->assertNotSame(MenuCache::key('test', ['page' => 1]), MenuCache::key('test', ['page' => 2]));

        $polish = MenuCache::key('test');
        app()->setLocale('en');
        $this->assertNotSame($polish, MenuCache::key('test'));
    }

    public function test_saving_a_dish_flushes_menu_cache(): void
    {
        $before = MenuCache::version();

        Menu::query()->firstOrFail()->touch();

        $this->assertSame($before + 1, MenuCache::version());
    }
}
```

- [ ] **Step 3: Uruchom i sprawdź, że nie przechodzą**

Run: `docker compose exec app php artisan test --filter=MenuCacheTest`
Expected: FAIL z `Class "App\Support\MenuCache" not found`.

- [ ] **Step 4: Napisz `app/Support/MenuCache.php`**

```php
<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

/**
 * Cache menu food hallu (gotowy HTML, lista restauracji).
 *
 * Każda zmiana dania, kategorii, pory posiłku, promocji, składnika albo zdjęcia podbija numer wersji
 * (AppServiceProvider), więc od razu używane są nowe klucze, a stare wpisy same wygasają po TTL.
 * TTL obsługuje też to, co zależy od godziny: dostępność dań w porach posiłków i koniec promocji.
 */
class MenuCache
{
    public const TTL = 300;

    protected const VERSION_KEY = 'foodhall.menu.version';

    public static function version(): int
    {
        return (int)Cache::rememberForever(self::VERSION_KEY, fn() => 1);
    }

    public static function key(string $name, array $context = []): string
    {
        return 'foodhall.menu.v'.self::version().'.'.$name.'.'.md5(serialize([App::getLocale(), $context]));
    }

    public static function remember(string $name, array $context, Closure $callback): mixed
    {
        return Cache::remember(self::key($name, $context), self::TTL, $callback);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }
}
```

W `app/Providers/AppServiceProvider.php` dodaj importy:

```php
use App\Support\MenuCache;
use Igniter\Cart\Models\Category;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Mealtime;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuSpecial;
use Igniter\Flame\Database\Attach\Media;
```

Na końcu metody `boot()` dodaj:

```php
        // Zmiana w panelu (danie, kategoria, pora posiłku, promocja, składnik, zdjęcie) od razu unieważnia cache menu
        foreach ([Menu::class, Category::class, Mealtime::class, MenuSpecial::class, Ingredient::class, Media::class] as $model) {
            $model::saved(fn() => MenuCache::flush());
            $model::deleted(fn() => MenuCache::flush());
        }
```

- [ ] **Step 5: Uruchom testy**

Run: `docker compose exec app php artisan test --filter=MenuCacheTest`
Expected: `3 passed`. Jeśli import `Igniter\Flame\Database\Attach\Media` zgłasza „class not found”, sprawdź właściwą przestrzeń nazw: `docker compose exec app grep -rl "^class Media" vendor/tastyigniter/core/src` i popraw import.

- [ ] **Step 6: Napisz testy `FoodHall` (restauracje z cache, koszyk bez N+1)**

`tests/Feature/FoodHallTest.php`:

```php
<?php

namespace Tests\Feature;

use App\FoodHall;
use Igniter\Cart\Models\Menu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Tests\TestCase;

class FoodHallTest extends TestCase
{
    use DatabaseTransactions;

    public function test_restaurants_come_from_cache_in_next_request(): void
    {
        $this->assertNotEmpty(FoodHall::restaurants());
        Once::flush(); // jak nowe żądanie

        DB::flushQueryLog();
        DB::enableQueryLog();
        FoodHall::restaurants();

        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_cart_grouping_query_count_does_not_grow_with_items(): void
    {
        FoodHall::restaurants();
        $menus = Menu::query()->limit(3)->get();
        $this->assertCount(3, $menus);
        $item = fn(Menu $menu) => (object)['id' => $menu->getKey()];

        DB::flushQueryLog();
        DB::enableQueryLog();
        FoodHall::groupCartByRestaurant(collect([$item($menus[0])]));
        $one = count(DB::getQueryLog());

        DB::flushQueryLog();
        FoodHall::groupCartByRestaurant($menus->map($item));
        $three = count(DB::getQueryLog());

        $this->assertSame($one, $three);
    }

    public function test_cart_items_grouped_by_restaurant_name(): void
    {
        $menu = Menu::query()
            ->whereHas('categories', fn($query) => $query->whereIn('categories.category_id', FoodHall::restaurants()->keys()))
            ->firstOrFail();

        $groups = FoodHall::groupCartByRestaurant(collect([(object)['id' => $menu->getKey()]]));

        $this->assertSame([FoodHall::restaurantOf($menu)->name], $groups->keys()->all());
    }
}
```

- [ ] **Step 7: Uruchom i sprawdź, że nie przechodzą**

Run: `docker compose exec app php artisan test --filter=FoodHallTest`
Expected:

- `test_restaurants_come_from_cache_in_next_request` FAIL (2 zapytania zamiast 0),
- pozostałe dwa FAIL z `Call to undefined method App\FoodHall::groupCartByRestaurant()`.

- [ ] **Step 8: Zmień `app/FoodHall.php`**

Dodaj import `use App\Support\MenuCache;` i zastąp metodę `restaurants()`:

```php
    public static function restaurants(): Collection
    {
        // once(): raz na żądanie; MenuCache: między żądaniami, do zmiany kategorii w panelu
        return once(fn() => MenuCache::remember('restaurants', [], fn() => Category::query()
            ->whereIsEnabled()
            ->where('parent_id', Category::query()->where('permalink_slug', self::RESTAURANTS_SLUG)->value('category_id') ?? 0)
            ->with('media')
            ->orderBy('priority')
            ->get()
            ->keyBy('category_id')
            ->toBase()));
    }
```

Dodaj na końcu klasy:

```php
    /**
     * Pozycje koszyka pogrupowane według nazwy restauracji ('' = danie bez restauracji).
     * Dania ładujemy jednym zapytaniem, bo $cartItem->model robi osobne find() przy każdym odczycie.
     */
    public static function groupCartByRestaurant(Collection $cartItems): Collection
    {
        $menus = Menu::query()
            ->with('categories')
            ->findMany($cartItems->pluck('id')->unique()->values()->all())
            ->keyBy(fn(Menu $menu) => $menu->getKey());

        return $cartItems->groupBy(fn($item) => self::restaurantOf($menus->get($item->id))?->name ?? '');
    }
```

- [ ] **Step 9: Użyj nowej metody w koszyku**

W `resources/views/foodhall/includes/cartbox/items.blade.php` zamień linię 6:

```blade
        @foreach (collect($cart->content()->all())->reverse()->groupBy(fn($item) => \App\FoodHall::restaurantOf($item->model)?->name ?? '') as $restaurantName => $cartItems)
```

na:

```blade
        @foreach (\App\FoodHall::groupCartByRestaurant(collect($cart->content()->all())->reverse()) as $restaurantName => $cartItems)
```

- [ ] **Step 10: Uruchom testy**

Run: `docker compose exec app php artisan test --filter=FoodHallTest`
Expected: `3 passed`

- [ ] **Step 11: Napisz testy cache strony menu**

`tests/Feature/MenuPageCacheTest.php`:

```php
<?php

namespace Tests\Feature;

use Igniter\Cart\Models\Menu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuPageCacheTest extends TestCase
{
    use DatabaseTransactions;

    public function test_menu_html_is_reused_between_requests(): void
    {
        $menu = Menu::query()->where('menu_status', 1)->firstOrFail();
        $this->get('/food-hall/menus')->assertOk()->assertSee($menu->menu_name);

        // Zmiana z pominięciem zdarzeń modelu: cache nie wie o niej, więc strona pokazuje stary HTML
        DB::table('menus')->where('menu_id', $menu->getKey())->update(['menu_name' => 'Zmiana bez zdarzeń']);

        $this->get('/food-hall/menus')->assertOk()->assertDontSee('Zmiana bez zdarzeń');
    }

    public function test_dish_change_in_panel_is_visible_immediately(): void
    {
        $this->get('/food-hall/menus')->assertOk();

        $menu = Menu::query()->where('menu_status', 1)->firstOrFail();
        $menu->menu_name = 'Danie po zmianie w panelu';
        $menu->save();

        $this->get('/food-hall/menus')->assertOk()->assertSee('Danie po zmianie w panelu');
    }
}
```

- [ ] **Step 12: Uruchom i sprawdź, że pierwszy test nie przechodzi**

Run: `docker compose exec app php artisan test --filter=MenuPageCacheTest`
Expected: `test_menu_html_is_reused_between_requests` FAIL (strona pokazuje „Zmiana bez zdarzeń”, bo nic nie jest w cache), `test_dish_change_in_panel_is_visible_immediately` PASS.

- [ ] **Step 13: Cache HTML menu w widoku**

Skopiuj obecny plik bez zmian:

Run (PC): `cp resources/views/foodhall/includes/menu/grouped.blade.php resources/views/foodhall/includes/menu/grouped-content.blade.php`

Zastąp całą treść `resources/views/foodhall/includes/menu/grouped.blade.php`:

```blade
{{--
    Menu food hallu z cache. Gotowy HTML (karty restauracji i 80 dań) budujemy raz,
    a nie przy każdym wejściu. Renderowanie jest w grouped-content.blade.php, unieważnianie w App\Support\MenuCache.
--}}
@php
    $__menuVars = \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']);
    $__menuHtml = \App\Support\MenuCache::remember('grouped', [
        'location' => \Igniter\Local\Facades\Location::current()?->getKey(),
        'orderType' => \Igniter\Local\Facades\Location::orderType(),
        'search' => $menuSearchTerm ?? '',
        'page' => method_exists($groupedMenuItems, 'currentPage') ? $groupedMenuItems->currentPage() : 1,
    ], fn() => view('igniter-orange::includes.menu.grouped-content', $__menuVars)->render());
@endphp
{!! $__menuHtml !!}
```

- [ ] **Step 14: Uruchom wszystkie testy**

Run: `docker compose exec app php artisan test`
Expected: `MenuPageCacheTest`, `MenuCacheTest`, `FoodHallTest`, `ServerTimingTest` przechodzą. `Feature\ExampleTest` ma ten sam wynik co w Task 1, Step 8.

Ręcznie na PC (`http://localhost:8000/food-hall/menus`):

- filtry restauracji i rodzajów dań działają,
- „Pokaż wszystko” działa,
- wyszukiwarka zmienia listę,
- dodanie dania pokazuje je w koszyku pod właściwą restauracją,
- zamówienie da się złożyć,
- po zmianie nazwy dania w panelu `/admin` nowa nazwa jest od razu w sklepie.

- [ ] **Step 15: Wdróż na Pi i zmierz Server-Timing po zmianie**

Pi: `cd ~/foodhall && git pull && bash loadtest/pi-setup.sh` (`PERF_TIMING=true` z kroku 1 nadal jest w `.env`, a `pi-setup.sh` wykonuje `optimize`).

PC: odśwież menu raz, żeby zapełnić cache, potem:

```bash
for i in 1 2 3 4 5; do curl -s -o /dev/null -D - http://192.168.1.16:8000/food-hall/menus | grep -i '^server-timing'; done
```

Expected: mediana `app;dur` wyraźnie niższa niż w kroku 1, liczba zapytań mniejsza o zapytania restauracji. Zanotuj też `db;dur`: jeśli to wciąż duża część czasu, kolejnym krokiem jest własny komponent listy menu bez zapytań przy trafieniu w cache (sekcja „Dalsze kroki”). Na koniec `PERF_TIMING=false`, `optimize`, restart `app`.

- [ ] **Step 16: Test smoke i ramp**

1. PC: `.\loadtest\pomiar.ps1 -Test smoke -Wersja v7`. Expected: wszystkie progi ✓.
2. Pi: `bash loadtest/pi-monitor.sh loadtest/wyniki/ramp-v7.csv`
3. PC: `.\loadtest\pomiar.ps1 -Test ramp -Wersja v7`
4. Pi: `Ctrl+C`. PC: `scp joszko@192.168.1.16:~/foodhall/loadtest/wyniki/ramp-v7.csv loadtest/wyniki/`
5. PC: `python loadtest/analiza.py loadtest/wyniki/ramp-v7`
6. PC: `python loadtest/porownaj.py loadtest/wyniki/ramp-v6 loadtest/wyniki/ramp-v7`

Expected: niższe p95 menu i CPU przy tej samej liczbie klientów niż w v6.

- [ ] **Step 17: Spójność zamówień i sprzątanie**

```bash
docker compose exec db mysql -ufoodhall -pfoodhall foodhall -e "select count(*) from orders where email like 'k6-%' and status_id > 0"
docker compose exec redis redis-cli -n 0 flushdb
docker compose restart app
vcgencmd measure_temp
```

- [ ] **Step 18: Lighthouse (Pi bez obciążenia, po ostygnięciu)**

Run (PC): `.\loadtest\lighthouse.ps1 -Wersja v7`, potem `python loadtest/lighthouse_podsumowanie.py v6 v7`
Expected: wyraźnie niższa „Odpowiedź serwera” (gotowy HTML menu z cache) i niższe FCP. Pozostałe audyty bez zmian. Te poprawia Task 8.

- [ ] **Step 19: Checkpoint (commit robi autor)**

Proponowany opis: `v7: cache HTML menu i listy restauracji, koszyk bez N+1`.

---

### Task 8: Poprawki frontendu z raportu Lighthouse (wersja v8)

Na podstawie Lighthouse (sekcja „Frontend: Lighthouse 13.9.1 na wersji v1”):

- usuwamy żądania blokujące renderowanie do innych serwerów: Font Awesome z cdnjs, Google Fonts, Leaflet z unpkg,
- poprawiamy dostępność: nazwy przycisków, kolejność nagłówków, kontrast, powiększanie,
- poprawiamy SEO: opis strony, link w banerze cookies,
- usuwamy przesunięcie układu przez logo.

Wygląd sklepu się nie zmienia, z wyjątkiem minimalnie ciemniejszego szarego i zielonego tekstu (kontrast). Food Hall działa wtedy także bez internetu w sieci lokalnej.

**Files:**
- Create: `tests/Feature/FrontendHeadTest.php`
- Create: `public/fonts/fontawesome/css/all.min.css`, `public/fonts/fontawesome/webfonts/*.woff2`, `public/fonts/fontawesome/LICENSE.txt`
- Create: `resources/views/foodhall/includes/head.blade.php`
- Create: `resources/views/foodhall/includes/scripts.blade.php`
- Create: `resources/views/foodhall/includes/eucookiebanner.blade.php`
- Modify: `resources/views/foodhall/includes/menu/item.blade.php` (cały plik)
- Modify: `database/seeders/FoodHallSeeder.php:151-156` (dane motywu)
- Modify: `loadtest/pi-setup.sh` (pobranie czcionek)

**Interfaces:**
- Consumes: `lighthouse.ps1`, `lighthouse_podsumowanie.py` (Task 1); `MenuCache` (Task 7: po zmianie widoków dań cache czyści `db:seed` w `pi-setup.sh`, bo `FoodHallSeeder` wywołuje `Cache::flush()`)
- Produces: widoki `igniter-orange::includes.head`, `igniter-orange::includes.scripts`, `igniter-orange::includes.eucookiebanner` z `resources/views/foodhall` (przestrzeń nazw `igniter-orange` ma pierwszeństwo dzięki `AppServiceProvider`); dane motywu `font-download = true`, `font-url` z 5 grubościami Inter

- [ ] **Step 1: Napisz testy HTML strony menu**

`tests/Feature/FrontendHeadTest.php`:

```php
<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendHeadTest extends TestCase
{
    protected function menuHtml(): string
    {
        $response = $this->get('/food-hall/menus');
        $response->assertOk();

        return $response->getContent();
    }

    public function test_no_render_blocking_resources_from_other_servers(): void
    {
        $html = $this->menuHtml();

        $this->assertStringNotContainsString('cdnjs.cloudflare.com', $html);
        $this->assertStringNotContainsString('unpkg.com/leaflet', $html);
        $this->assertStringContainsString('/fonts/fontawesome/css/all.min.css', $html);
    }

    public function test_viewport_allows_zoom_and_page_has_description(): void
    {
        $html = $this->menuHtml();

        $this->assertStringNotContainsString('user-scalable=no', $html);
        $this->assertStringNotContainsString('maximum-scale=1', $html);
        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]+">/', $html);
    }

    public function test_every_dish_button_has_accessible_name_and_dish_heading_is_h4(): void
    {
        $html = $this->menuHtml();
        $dishes = substr_count($html, '<h4 class="menu-name');
        $named = substr_count($html, 'aria-label="Dodaj do koszyka: ') + substr_count($html, 'aria-label="Niedostępne teraz: ');

        $this->assertGreaterThan(0, $dishes);
        $this->assertSame($dishes, $named);
        $this->assertStringNotContainsString('<h6 class="menu-name', $html);
    }

    public function test_cookie_banner_uses_button_instead_of_javascript_link(): void
    {
        $html = $this->menuHtml();

        $this->assertStringNotContainsString('javascript:void(0)', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*id="eu-cookie-action"/', $html);
    }
}
```

- [ ] **Step 2: Uruchom i sprawdź, że nie przechodzą**

Run: `docker compose exec app php artisan test --filter=FrontendHeadTest`
Expected: 4 testy FAIL:

- strona zawiera `cdnjs.cloudflare.com`,
- `user-scalable=no` w viewport,
- 0 nagłówków `<h4 class="menu-name`,
- `javascript:void(0)` w banerze.

- [ ] **Step 3: Font Awesome 6.5.1 z własnego serwera**

Ta sama wersja co z cdnjs. Licencja: ikony CC BY 4.0, czcionki SIL OFL 1.1, kod MIT, więc pliki można dołączyć do repozytorium razem z `LICENSE.txt`.

Run (PC, Git Bash, w folderze projektu):

```bash
tmp=$(mktemp -d)
(cd "$tmp" && npm pack @fortawesome/fontawesome-free@6.5.1 --silent && tar -xzf fortawesome-fontawesome-free-6.5.1.tgz)
mkdir -p public/fonts/fontawesome/css public/fonts/fontawesome/webfonts
cp "$tmp/package/css/all.min.css" public/fonts/fontawesome/css/
cp "$tmp/package/webfonts/"*.woff2 public/fonts/fontawesome/webfonts/
cp "$tmp/package/LICENSE.txt" public/fonts/fontawesome/
rm -rf "$tmp"
ls public/fonts/fontawesome/webfonts
```

Expected: `fa-brands-400.woff2 fa-regular-400.woff2 fa-solid-900.woff2 fa-v4compatibility.woff2`. `all.min.css` odwołuje się do `../webfonts/*.woff2` (a zapasowo do `.ttf`, których przeglądarki z obsługą woff2 nie pobierają).

- [ ] **Step 4: Nadpisz `<head>` motywu**

`resources/views/foodhall/includes/head.blade.php` (oryginał: `vendor/tastyigniter/ti-theme-orange/resources/views/includes/head.blade.php`):

```blade
{{--
    <head> strony (nadpisuje includes/head motywu Orange). Zmiany względem oryginału:
    - viewport bez blokady powiększania (dostępność),
    - opis strony, gdy strona nie ma własnego (SEO),
    - czcionka Inter z naszego serwera, gdy włączone jest pobieranie (motyw sprawdza $theme->font['download'],
      a ustawienie nazywa się 'font-download', więc w oryginale pobieranie nigdy nie działa),
    - Font Awesome z naszego serwera zamiast cdnjs,
    - bez mapy Leaflet: food hall ma tylko odbiór na miejscu, mapa adresu dostawy jest zbędna,
    - kontrast tekstu co najmniej 4,5:1 i stały rozmiar logo (bez przesuwania układu).
--}}
{!! str_replace(', maximum-scale=1, user-scalable=no', '', get_metas()) !!}
<meta name="csrf-token" content="{{ csrf_token() }}">
@if ($favicon = $theme->favicon)
    <link href="{{ media_url($favicon) }}" rel="shortcut icon" type="image/ico">
@elseif ($site_logo !== 'no_photo.png')
    <link href="{{ media_thumb($site_logo, ['width' => 64, 'height' => 64]) }}" rel="shortcut icon" type="image/ico">
@else
    {!! get_favicon() !!}
@endif
<title>{{ lang(get_title() ?? '').lang('igniter.orange::default.title_separator').setting('site_name') }}</title>
<meta name="description" content="{{ $page->description ?: 'Food Hall: dania z 10 restauracji w jednym koszyku, odbiór na miejscu.' }}">
@if ($page->keywords)
    <meta name="keywords" content="{{ $page->keywords }}">
@endif
@if ($theme->{'font-download'})
    @googlefonts
@else
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ $theme->{'font-url'} ?: 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap' }}" rel="stylesheet">
@endif
<link rel="preload" href="{{ asset('fonts/fontawesome/webfonts/fa-solid-900.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('fonts/fontawesome/css/all.min.css') }}">
{!! preg_replace('#<link[^>]*leaflet[^>]*>\s*#i', '', \Igniter\System\Facades\Assets::getCss()) !!}
@stack('styles')
<style>
    /* Kontrast co najmniej 4,5:1 (WCAG AA): kolory Bootstrapa 5.3 zamiast jaśniejszych z motywu */
    .text-muted { color: #6c757d !important; }
    .text-success { color: #198754 !important; }
    /* Logo ma stałe wymiary, więc nie przesuwa układu po wczytaniu */
    .navbar-brand .img-logo { width: var(--logo-height, 40px); height: var(--logo-height, 40px); object-fit: contain; }
</style>
@if (!empty($theme->custom_css))
    <style>{{$theme->custom_css}}</style>
@endif
```

- [ ] **Step 5: Nadpisz skrypty i baner cookies**

`resources/views/foodhall/includes/scripts.blade.php` (oryginał: `…/ti-theme-orange/resources/views/includes/scripts.blade.php`):

```blade
{{-- Skrypty strony (nadpisuje includes/scripts motywu Orange): bez mapy Leaflet, bo food hall ma tylko odbiór na miejscu --}}
{!! Assets::getJsVars() !!}
{!! preg_replace('#<script[^>]*leaflet[^>]*>\s*</script>\s*#i', '', \Igniter\System\Facades\Assets::getJs()) !!}
@stack('scripts')
{!! $theme->ga_tracking_code !!}
@if (!empty($theme->custom_js))
    <script type="text/javascript">{!! $theme->custom_js !!}</script>
@endif
```

`resources/views/foodhall/includes/eucookiebanner.blade.php` (oryginał: `…/ti-theme-orange/resources/views/includes/eucookiebanner.blade.php`; zmiana: `<button>` zamiast `<a href="javascript:void(0);">`, skrypt motywu szuka elementu po `#eu-cookie-action`):

```blade
{{-- Baner cookies (nadpisuje motyw Orange): przycisk zamiast linku "javascript:void(0)" (SEO, dostępność) --}}
@php
    $privacyPage = \Igniter\Pages\Models\Page::find($theme->gdpr_more_info_link)
@endphp
<div
    id="euCookieBanner"
    data-control="cookie-banner"
    data-active="{{ $theme->enable_gdpr }}"
    style="display:none;"
>
    <div
        style="background-color: {{ $theme->gdpr_background_color }}; color: {{ $theme->gdpr_text_color }};"
    >
        <div class="container">
            <div class="d-flex align-items-center">
                <p id="eu-cookie-message" class="mb-0">
                    <span>{{ $theme->gdpr_cookie_message }}</span>
                    <a
                        href="{{ page_url($privacyPage ? $privacyPage->permalink_slug : '') }}"
                    >{{ $theme->gdpr_more_info_text }}</a>
                </p>
                <button
                    type="button"
                    id="eu-cookie-action"
                    class="btn btn-secondary ms-auto"
                >{{ $theme->gdpr_accept_text }}</button>
            </div>
        </div>
    </div>
</div>
```

- [ ] **Step 6: Przycisk „+” z nazwą i nagłówek dania `h4`**

Zastąp całą treść `resources/views/foodhall/includes/menu/item.blade.php`:

```blade
<div
    id="menu{{ $menuItemData->id }}"
    @class([
        'bg-white h-100 p-3 border rounded shadow-sm',
        'shadow-hover cursor-pointer' => $menuItemData->mealtimeIsAvailable(),
        'cursor-no-drop' => !$menuItemData->mealtimeIsAvailable(),
    ])
    @if($menuItemData->mealtimeIsAvailable())
        @if($menuItemData->hasOptions())
            data-toggle="orange-modal"
            data-component="igniter-orange::cart-item-modal"
            data-arguments='{"menuId": {{ $menuItemData->id }}}'
        @else
            wire:click="$dispatch('cart-box:add-item', {menuId: {{ $menuItemData->id }}, quantity: {{ $menuItemData->minimumQuantity }}})"
            data-control="menu-item"
        @endif
    @endif
>
    @unless($showThumb)
    {{-- Przycisk z samą ikoną: nazwa dla czytników ekranu w aria-label --}}
    <button
        type="button"
        class="btn btn-outline-secondary rounded py-1 px-2 float-end"
        aria-label="{{ ($menuItemData->mealtimeIsAvailable() ? 'Dodaj do koszyka: ' : 'Niedostępne teraz: ').$menuItemData->name }}"
    >
        <i @class([
            'fa fa-plus' => $menuItemData->mealtimeIsAvailable(),
            'far fa-clock' => !$menuItemData->mealtimeIsAvailable()
        ])
           aria-hidden="true"
           wire:loading.class="fa-spinner fa-spin"
        ></i>
    </button>
    @endunless
    <div class="d-flex flex-row">
        <div class="menu-content flex-grow-1 me-3">
            {{-- h4 pod h3 restauracji (kolejność nagłówków), wygląd jak dotąd dzięki klasie h6 --}}
            <h4 class="menu-name h6 fw-bold mb-1">{{ $menuItemData->name }}</h4>
            @if ($itemRestaurant = \App\FoodHall::restaurantOf($menuItemData->model))
                <p class="text-primary small mb-1"><i class="fa fa-store me-1" aria-hidden="true"></i>{{ $itemRestaurant->name }}</p>
            @endif
            <p class="menu-desc text-muted mb-2">
                {!! $menuItemData->description !!}
            </p>
        </div>
        @if($showThumb)
            <div
                class="col-3 p-0 me-3 menu-item-image align-self-center rounded"
                style="
                    background: url('{{ $menuItemData->getThumb() }}') no-repeat center center;
                    background-size: cover;
                    width: {{$menuThumbWidth}}px;
                    height: {{$menuThumbHeight}}px;
                    ">
            </div>
        @endif
    </div>
    <div style="--bs-breadcrumb-divider: '·';">
        <div class="breadcrumb">
            <div class="breadcrumb-item">
                <span class="menu-price">
                    @if ($menuItemData->specialIsActive())
                        <s class="text-muted">{!! currency_format($menuItemData->priceBeforeSpecial) !!}</s>
                    @endif
                    {!! $menuItemData->price() > 0 ? currency_format($menuItemData->price()) : lang('igniter::main.text_free') !!}
                </span>
            </div>
            @if ($menuItemData->specialIsActive() && $menuItemData->specialDaysRemaining())
                <div class="breadcrumb-item menu-meta">
                    <span
                        class="text-warning"
                    >{!! sprintf(lang('igniter.local::default.text_end_elapsed'), $menuItemData->specialDaysRemaining()) !!}</span>
                </div>
            @endif
            @if (!$menuItemData->mealtimeIsAvailable())
                <div class="breadcrumb-item">
                    <i class="far fa-clock text-danger" aria-hidden="true"></i>
                    <small class="text-danger">@lang('igniter.cart::default.mealtimes.text_available') {{ $menuItemData->mealtimeTitles() }}</small>
                </div>
            @endif
        </div>
    </div>
    <div class="layout-scrollable w-100">
        @includeWhen($menuItemData->hasIngredients(), 'igniter-orange::includes.menu.ingredients', [
            'ingredients' => $menuItemData->ingredients()
        ])
    </div>
</div>
```

- [ ] **Step 7: Czcionka Inter z własnego serwera (seeder + `pi-setup.sh`)**

W `database/seeders/FoodHallSeeder.php` rozszerz tablicę w `array_merge($theme->data ?: [], [...])` (linie 151–156):

```php
            $theme->data = array_merge($theme->data ?: [], [
                'gdpr_cookie_message' => 'Ta strona używa plików cookie, żeby działał koszyk i logowanie.',
                'gdpr_more_info_text' => 'Więcej informacji',
                'gdpr_more_info_link' => (string)DB::table('pages')->where('permalink_slug', 'policy')->value('page_id'),
                'gdpr_accept_text' => 'OK',
                // Czcionka Inter z naszego serwera (spatie/laravel-google-fonts z motywu), tylko używane grubości zamiast 9
                'font-download' => true,
                'font-url' => 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap',
            ]);
```

W `loadtest/pi-setup.sh` po linii `run php artisan db:seed --force` dodaj:

```bash
# Czcionka Inter do storage/app/public/fonts (potem serwuje ją nginx, bez Google Fonts)
run php artisan google-fonts:fetch
```

Lokalnie (PC):

```bash
docker compose run --rm app php artisan db:seed --force
docker compose run --rm app php artisan google-fonts:fetch
ls storage/app/public/fonts
```

Expected: w `storage/app/public/fonts` jest folder z plikami `.woff2` i `.css` czcionki Inter.

- [ ] **Step 8: Uruchom testy**

Run: `docker compose exec app php artisan test`
Expected:

- `FrontendHeadTest` 4 passed,
- `MenuPageCacheTest`, `MenuCacheTest`, `FoodHallTest`, `ServerTimingTest` passed,
- `Feature\ExampleTest` bez zmian względem Task 1.

Sprawdzenie, że czcionka przyszła z naszego serwera: `curl -s http://localhost:8080/food-hall/menus | grep -c 'fonts.googleapis.com'`
Expected: `0`.

- [ ] **Step 9: Sprawdź ręcznie w przeglądarce (PC)**

Otwórz `http://localhost:8080/food-hall/menus` z DevTools (F12):

1. Zakładka Console: brak błędów, a w szczególności brak `L is not defined` po usunięciu Leaflet. Jeśli taki błąd jest, cofnij tylko `preg_replace` z Leaflet w `head.blade.php` i `scripts.blade.php`, a w uwagach do v8 zanotuj, że Leaflet zostaje.
2. Zakładka Network (filtr „Domain”): wszystkie żądania idą do `localhost:8080`, nie ma `cdnjs`, `unpkg`, `fonts.googleapis.com`, `fonts.gstatic.com`.
3. Wygląd: ikony (plus, sklep, zegar) i czcionka jak wcześniej, logo nie „skacze” przy ładowaniu.
4. Baner cookies: „OK” zamyka baner. Dodaj danie do koszyka i złóż zamówienie.
5. Powiększenie gestem/`Ctrl +` w trybie urządzenia mobilnego działa.

- [ ] **Step 10: Lighthouse lokalnie (szybka kontrola przed wdrożeniem)**

Run (PC): `.\loadtest\lighthouse.ps1 -Wersja lokalnie-v8 -Url http://localhost:8080/food-hall/menus -Przebiegi 1`
Expected względem pomiaru lokalnego v1 z sekcji „Diagnoza”:

- „Żądania do innych serwerów” = 0,
- dostępność wyższa niż 85, SEO wyższe niż 83,
- CLS desktop poniżej 0,1.

Usuń próbę: `Remove-Item loadtest\wyniki\lighthouse\lighthouse-lokalnie-v8-*, loadtest\wyniki\lighthouse-lokalnie-v8.json`.

- [ ] **Step 11: Wdróż na Pi, test smoke i ramp**

Pi: `cd ~/foodhall && git pull && bash loadtest/pi-setup.sh`. `db:seed` czyści cache, więc HTML menu buduje się już z nowych widoków. Sprawdzenie: `ls storage/app/public/fonts` pokazuje pliki Inter.

1. PC: `.\loadtest\pomiar.ps1 -Test smoke -Wersja v8`. Expected: wszystkie progi ✓.
2. Pi: `bash loadtest/pi-monitor.sh loadtest/wyniki/ramp-v8.csv`
3. PC: `.\loadtest\pomiar.ps1 -Test ramp -Wersja v8`
4. Pi: `Ctrl+C`. PC: `scp joszko@192.168.1.16:~/foodhall/loadtest/wyniki/ramp-v8.csv loadtest/wyniki/`
5. PC: `python loadtest/analiza.py loadtest/wyniki/ramp-v8`
6. PC: `python loadtest/porownaj.py loadtest/wyniki/ramp-v7 loadtest/wyniki/ramp-v8`

Expected: wyniki ramp jak w v7 (k6 nie pobiera czcionek ani ikon), co potwierdza, że zmiany frontendu nie obciążyły serwera.

- [ ] **Step 12: Spójność zamówień i sprzątanie**

```bash
docker compose exec db mysql -ufoodhall -pfoodhall foodhall -e "select count(*) from orders where email like 'k6-%' and status_id > 0"
docker compose exec redis redis-cli -n 0 flushdb
docker compose restart app
vcgencmd measure_temp
```

- [ ] **Step 13: Lighthouse na Pi (bez obciążenia, po ostygnięciu)**

Run (PC): `.\loadtest\lighthouse.ps1 -Wersja v8`, potem `python loadtest/lighthouse_podsumowanie.py v7 v8` i `python loadtest/lighthouse_podsumowanie.py v1 v8`
Expected:

- „Żądania do innych serwerów” = 0,
- dostępność i SEO wyższe niż w v7,
- CLS desktop poniżej 0,1,
- FCP i LCP na telefonie niższe niż w v7 (mniej żądań blokujących renderowanie).

- [ ] **Step 14: Checkpoint (commit robi autor)**

Proponowany opis: `v8: frontend bez zewnętrznych zasobów, dostępność i SEO wg Lighthouse`.

---

### Task 9: Pełny zestaw testów wersji końcowej i aktualizacja dokumentacji

**Files:**
- Modify: `README.md` (tabela postępu, sekcja „Plan optymalizacji”)
- Modify: `loadtest/README.md` (opis środowiska v8, Lighthouse)

**Interfaces:**
- Consumes: wyniki `ramp-v2` … `ramp-v8`, `lighthouse-v1.json` … `lighthouse-v8.json`, `porownaj.py`, `lighthouse_podsumowanie.py`, `pomiar.ps1`

- [ ] **Step 1: Wyznacz nowe maksimum z ramp-v8**

Run (PC): `python loadtest/analiza.py loadtest/wyniki/ramp-v8`
Zapisz największą liczbę klientów, przy której `ok` = true (p95 < 3 s i błędy < 1%). Oznaczmy ją jako `MAX`. Jeśli spełnia ją nawet 200 klientów, przyjmij `MAX = 200`.

- [ ] **Step 2: Test lunch (szczyt = MAX) i soak (ok. 70% MAX)**

Dla każdego testu (wstaw liczby wyznaczone w kroku 1, np. `PEAK=150` i `VUS=105`):

1. Pi: `bash loadtest/pi-monitor.sh loadtest/wyniki/lunch-v8.csv`
2. PC: `.\loadtest\pomiar.ps1 -Test lunch -Wersja v8 -K6Env "PEAK=<MAX>"`
3. Pi: `Ctrl+C`, sprzątanie sesji i ostudzenie (Task 8, Step 12), potem `bash loadtest/pi-monitor.sh loadtest/wyniki/soak-v8.csv`
4. PC: `.\loadtest\pomiar.ps1 -Test soak -Wersja v8 -K6Env "VUS=<70% MAX>"`
5. Pi: `Ctrl+C`. PC: `scp` obu plików CSV, potem `python loadtest/analiza.py loadtest/wyniki/lunch-v8` i `python loadtest/analiza.py loadtest/wyniki/soak-v8`

Expected: lunch: p95 wraca do poziomu sprzed szczytu w ciągu ok. 20 s po szczycie. Soak: RAM Pi nie rośnie, brak throttlingu. Oba testy: 0 błędów 5xx, a liczba zamówień w bazie zgadza się z `orders_ok`.

- [ ] **Step 3: Porównanie końcowe v1 → v8**

Run:

```powershell
python loadtest/porownaj.py loadtest/wyniki/ramp-v1 loadtest/wyniki/ramp-v8
python loadtest/lighthouse_podsumowanie.py v1 v8
```

Wklej obie tabele do `README.md` pod nagłówkiem `### Wynik końcowy: v1 → v8` (nowa podsekcja w „Plan optymalizacji”): najpierw serwer pod obciążeniem (k6), potem frontend (Lighthouse, mobile i desktop).

- [ ] **Step 4: Uzupełnij tabelę postępu w `README.md`**

Zastąp tabelę w sekcji „Tabela postępu” wersją z wierszem na każdą wersję. Skąd brać wartości:

- maks. `rps` z `levels` oraz `p95` i `errors_pct` dla `vus` 50 i 100: `loadtest/wyniki/ramp-vN-analiza.json`,
- „Lighthouse mobile” (wydajność) i „LCP mobile”: `loadtest/wyniki/lighthouse-vN.json` → `mobile.performance`, `mobile.lcp_ms`,
- zapytania SQL: pomiary Server-Timing (Task 1, 7).

```markdown
| Wersja | Zmiana | Żądania/s (maks.) | p95 przy 50 | p95 przy 100 | Nieudane przy 50 | SQL / menu | Lighthouse mobile | LCP mobile | Uwagi |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| **v1** | stan wyjściowy | 17,6 | 0,86 s | 4,61 s | 1,77% | (Task 1) | (Task 1) | (Task 1) | wąskie gardło: CPU/PHP |
| v2 | Wi-Fi bez oszczędzania energii | | | | | | | | |
| v3 | nginx + PHP-FPM, OPcache | | | | | | | | |
| v4 | CSS/JS z cache nginx, gzip | | | | | | | | |
| v5 | tryb produkcyjny | | | | | | | | |
| v6 | Redis: sesje i cache | | | | | | | | |
| v7 | cache menu, koszyk bez N+1 | | | | | | | | |
| v8 | frontend wg Lighthouse | | | | | | | | |
```

Wypełnij wszystkie puste komórki liczbami z plików wyników. W kolumnie „Uwagi” wpisz jedno zdanie: co się zmieniło i czy któryś krok czegoś nie poprawił.

- [ ] **Step 5: `loadtest/README.md`: opis środowiska i Lighthouse**

Zastąp akapit pod tabelą plików (po zmianach z Task 3) opisem:

```markdown
Od wersji v8 aplikacja działa w konfiguracji produkcyjnej: nginx (pliki statyczne, cache CSS/JS, gzip) → PHP-FPM (8 procesów, OPcache)
→ MySQL 8.4 i Redis 7 (sesje, cache). `APP_ENV=production`, `APP_DEBUG=false`, konfiguracja i trasy w cache (`php artisan optimize`).
Czcionki i ikony są serwowane z Pi, więc strona nie potrzebuje internetu.
Wyniki wersji v1 (`php artisan serve`, tryb debug, pliki) zostają w `wyniki/*-v1.*` jako punkt odniesienia.
```

Do tabeli plików dopisz:

```markdown
| `lighthouse.ps1` | Lighthouse strony menu (3× mobile, 3× desktop) z PC; podsumowanie w `wyniki/lighthouse-<wersja>.json` |
| `lighthouse_podsumowanie.py` | mediana z raportów Lighthouse i porównanie dwóch wersji |
```

- [ ] **Step 6: Checkpoint (commit robi autor)**

Proponowany opis: `Wyniki wersji v8 (ramp, lunch, soak, Lighthouse) i porównanie z v1`.

---

## Dalsze kroki (poza tym planem; decyzja po wynikach v8)

- **Własny komponent listy menu**, jeśli Server-Timing po v7 pokaże, że duża część czasu menu to wciąż zapytania `ListMenuItems` (80 dań z relacjami). Wtedy przy trafieniu w cache komponent pomija zapytania. Wymaga zastąpienia `igniter-orange::menu-item-list` (klasa motywu jest `final`, więc to osobna klasa rejestrowana pod tym samym kodem).
- **Mniejsze paczki CSS/JS motywu**: Lighthouse pokazuje 319 z 348 KiB nieużywanego CSS i 332 z 426 KiB nieużywanego JS w `app.js` (cały Bootstrap, jQuery itd.). Wymaga własnej przebudowy paczek motywu (np. PurgeCSS z listą klas dodawanych dynamicznie przez Livewire/Alpine) i testu wszystkich stron, nie tylko menu.
- **Kolor główny motywu** #ff4900 ma kontrast 3,38:1 z białym (wymagane 4,5:1). Ciemniejszy pomarańczowy, np. #c2410c (5,18:1), poprawi dostępność, ale to zmiana wyglądu marki: decyzja autora. Zmiana w panelu: Wygląd → Motywy → Orange → Kolory → Primary, potem zapis (przebudowuje CSS motywu).
- **k6 browser (Web Vitals pod obciążeniem)**: moduł `k6/browser` mierzy LCP/FCP w prawdziwej przeglądarce. Połączony z testem ramp pokazałby, jak strona ładuje się u klienta, gdy serwer jest zajęty (Lighthouse mierzy tylko nieobciążony serwer).
- **Laravel Octane (FrankenPHP/Swoole)**: aplikacja w pamięci zamiast startu przy każdym żądaniu. Największy możliwy zysk, ale zgodność TastyIgniter z długo żyjącymi procesami jest niesprawdzona.
- **Strojenie MySQL**: w v1 baza zużywała do ok. 45% jednego rdzenia, więc to nie jest teraz wąskie gardło. Wrócić do tego, jeśli po v7 udział bazy w CPU wyraźnie wzrośnie.
- **Powtórzenia testów**: każdy test zrobić 2–3 razy, żeby poznać rozrzut wyników (ograniczenie z raportu v1).

## Self-review

- Pokrycie diagnozy:
  - CSS/JS przez PHP → Task 4,
  - `artisan serve` / 4 procesy → Task 3,
  - tryb deweloperski → Task 5,
  - sesje i cache w plikach → Task 6,
  - menu renderowane od zera i ok. 39 zapytań → Task 7 (zmierzone w Task 1 i 7),
  - brak kompresji → Task 4,
  - błędy Wi-Fi → Task 2,
  - plan usprawnień z `README.md` (6 pozycji) → Taski 2–7.
- Pokrycie Lighthouse:
  - kompresja i cache → Task 4,
  - niezminifikowany Livewire → Task 5,
  - odpowiedź serwera → Taski 3–7,
  - zasoby z innych serwerów, dostępność (nazwy przycisków, nagłówki, kontrast szary/zielony, viewport), SEO (opis, link w banerze), CLS (logo, czcionka) → Task 8,
  - nieużywany CSS/JS i kolor główny → Dalsze kroki (świadomie),
  - bfcache → świadomie bez zmian.
- Pomiar frontendu w każdej wersji: Task 1 (v1) i krok „Lighthouse” w Taskach 2–8.
- Nazwy spójne między taskami:
  - `MenuCache::remember/flush/version/key`, `FoodHall::groupCartByRestaurant`, `RequestProfiler::header`,
  - `pomiar.ps1 -Test -Wersja -Pi -K6Env`, `lighthouse.ps1 -Wersja -Pi -Url -Przebiegi`,
  - `porownaj.py change/compare`, `lighthouse_podsumowanie.py summarize_report/median_summary/summarize_version/table`.
- Jedyne miejsca do uzupełnienia w trakcie to dane z pomiarów (MAX, wartości w tabeli postępu). Nie da się ich znać przed testem.
