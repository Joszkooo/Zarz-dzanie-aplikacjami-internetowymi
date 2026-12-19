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
