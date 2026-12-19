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
