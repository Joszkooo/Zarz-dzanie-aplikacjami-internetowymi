"""Liczy wyniki testu k6 do raportu.

Użycie (na PC, w folderze projektu):
    python loadtest/analiza.py loadtest/wyniki/ramp-v1

Czyta:
    ramp-v1-k6.csv.gz   surowe pomiary k6 (opcja --out csv=...)
    ramp-v1.csv         zapis z pi-monitor.sh (jeśli jest)
Zapisuje:
    ramp-v1-analiza.json   tabele do raportu
i wypisuje tabelę "liczba klientów -> wyniki".
"""

import csv
import gzip
import json
import re
import sys
from collections import defaultdict
from pathlib import Path

WINDOW = 10  # sekund na jeden punkt wykresu
MIN_LEVEL_SECONDS = 45  # poziom liczby klientów liczy się, jeśli trwał co najmniej tyle


def pct(values, p):
    if not values:
        return None
    values = sorted(values)
    k = (len(values) - 1) * p / 100
    lo = int(k)
    hi = min(lo + 1, len(values) - 1)
    return round(values[lo] + (values[hi] - values[lo]) * (k - lo), 1)


def read_k6(path):
    sec = defaultdict(lambda: {'dur': [], 'wait': [], 'reqs': 0, 'failed': 0, 'vus': 0,
                               'orders_ok': 0, 'orders_failed': 0, 'cart_adds': 0, 'by_name': defaultdict(list)})
    with gzip.open(path, 'rt', newline='') as f:
        for row in csv.DictReader(f):
            m = row['metric_name']
            t = int(row['timestamp'])
            v = float(row['metric_value'])
            s = sec[t]
            if m == 'http_req_duration':
                s['dur'].append(v)
                s['by_name'][row['name']].append(v)
            elif m == 'http_req_waiting':
                s['wait'].append(v)
            elif m == 'http_reqs':
                s['reqs'] += 1
            elif m == 'http_req_failed':
                s['failed'] += int(v)
            elif m == 'vus':
                s['vus'] = max(s['vus'], int(v))
            elif m in ('orders_ok', 'orders_failed', 'cart_adds'):
                s[m] += int(v)
    return sec


def to_mb(text):
    m = re.match(r'([\d.]+)\s*([KMG]i?B)', text or '')
    if not m:
        return None
    n, unit = float(m.group(1)), m.group(2)[0]
    return round(n * {'K': 1 / 1024, 'M': 1, 'G': 1024}[unit], 1)


def read_monitor(path, start, end):
    """Wiersze z pi-monitor.sh mają tylko godzinę czasu lokalnego Pi. Dopasowujemy strefę czasową,
    w której pomiary Pi pokrywają się z czasem testu."""
    if not path.exists():
        return {}
    rows = list(csv.DictReader(path.open(encoding='utf-8')))

    def epochs(offset_h):
        out = {}
        for r in rows:
            h, mi, s = map(int, r['czas'].split(':'))
            sod = h * 3600 + mi * 60 + s
            base = (start + offset_h * 3600) // 86400 * 86400
            e = base + sod - offset_h * 3600
            e += min((-86400, 0, 86400), key=lambda d: abs(e + d - start))
            out[e] = r
        return out

    best = max(range(-12, 15), key=lambda o: sum(start - 60 <= e <= end + 60 for e in epochs(o)))
    return epochs(best)


def num(x):
    try:
        return float(x)
    except (TypeError, ValueError):
        return None


def main(prefix):
    prefix = Path(prefix)
    sec = read_k6(prefix.parent / f'{prefix.name}-k6.csv.gz')
    start, end = min(sec), max(sec)
    mon = read_monitor(prefix.parent / f'{prefix.name}.csv', start, end)

    # Przebieg w czasie, co WINDOW sekund.
    timeline = []
    for w in range(start, end + 1, WINDOW):
        ss = [sec[t] for t in range(w, w + WINDOW) if t in sec]
        dur = [d for s in ss for d in s['dur']]
        reqs = sum(s['reqs'] for s in ss)
        ms = [r for t, r in mon.items() if w <= t < w + WINDOW]
        timeline.append({
            't': w - start,
            'vus': max((s['vus'] for s in ss), default=0),
            'rps': round(reqs / WINDOW, 1),
            'p50': pct(dur, 50), 'p95': pct(dur, 95),
            'errors_pct': round(100 * sum(s['failed'] for s in ss) / reqs, 1) if reqs else 0,
            'cpu': num(ms[-1]['cpu_proc']) if ms else None,
            'temp': num(ms[-1]['temp_c']) if ms else None,
            'load1': num(ms[-1]['load1']) if ms else None,
        })

    # Wyniki na każdym poziomie liczby klientów (schodki w ramp, szczyt w lunch).
    by_level = defaultdict(list)
    for t, s in sec.items():
        if s['vus']:
            by_level[s['vus']].append(t)
    levels = []
    for vus in sorted(by_level):
        ts = sorted(by_level[vus])
        if len(ts) < MIN_LEVEL_SECONDS:
            continue
        dur = [d for t in ts for d in sec[t]['dur']]
        wait = [d for t in ts for d in sec[t]['wait']]
        reqs = sum(sec[t]['reqs'] for t in ts)
        failed = sum(sec[t]['failed'] for t in ts)
        menu = [d for t in ts for d in sec[t]['by_name'].get('menu', [])]
        order = [d for t in ts for d in sec[t]['by_name'].get('confirm_order', [])]
        ms = [r for t, r in mon.items() if ts[0] <= t <= ts[-1]]
        cpus = [num(r['cpu_proc']) for r in ms if num(r['cpu_proc']) is not None]
        temps = [num(r['temp_c']) for r in ms if num(r['temp_c']) is not None]
        rams = [num(r['ram_mb']) for r in ms if num(r['ram_mb']) is not None]
        p95 = pct(dur, 95)
        err = round(100 * failed / reqs, 2) if reqs else 0
        levels.append({
            'vus': vus, 'seconds': len(ts), 'requests': reqs,
            'rps': round(reqs / len(ts), 1),
            'p50': pct(dur, 50), 'p95': p95, 'p99': pct(dur, 99), 'max': round(max(dur), 1) if dur else None,
            'server_p95': pct(wait, 95),
            'menu_p95': pct(menu, 95), 'order_p95': pct(order, 95),
            'errors_pct': err,
            'orders_ok': sum(sec[t]['orders_ok'] for t in ts),
            'orders_failed': sum(sec[t]['orders_failed'] for t in ts),
            'cpu_avg': round(sum(cpus) / len(cpus), 1) if cpus else None,
            'temp_max': max(temps) if temps else None,
            'ram_max_mb': max(rams) if rams else None,
            'ok': p95 is not None and p95 < 3000 and err < 1,
        })

    throttled = sorted({r['throttled'] for r in mon.values() if r.get('throttled') not in (None, '', '0x0')})
    result = {
        'test': prefix.name,
        'duration_s': end - start,
        'totals': {
            'requests': sum(s['reqs'] for s in sec.values()),
            'failed': sum(s['failed'] for s in sec.values()),
            'orders_ok': sum(s['orders_ok'] for s in sec.values()),
            'orders_failed': sum(s['orders_failed'] for s in sec.values()),
            'cart_adds': sum(s['cart_adds'] for s in sec.values()),
            'max_vus_ok': max((lv['vus'] for lv in levels if lv['ok']), default=None),
        },
        'monitor_rows': len(mon),
        'throttled': throttled,
        'levels': levels,
        'timeline': timeline,
    }
    out = prefix.parent / f'{prefix.name}-analiza.json'
    out.write_text(json.dumps(result, ensure_ascii=False, indent=1), encoding='utf-8')

    print(f"{'klienci':>8} {'żąd/s':>6} {'p50 ms':>7} {'p95 ms':>7} {'p99 ms':>7} {'błędy %':>8} "
          f"{'zamów.':>6} {'CPU %':>6} {'temp':>5}  granica")
    for lv in levels:
        print(f"{lv['vus']:>8} {lv['rps']:>6} {lv['p50'] or '-':>7} {lv['p95'] or '-':>7} {lv['p99'] or '-':>7} "
              f"{lv['errors_pct']:>8} {lv['orders_ok']:>6} {lv['cpu_avg'] or '-':>6} {lv['temp_max'] or '-':>5}  "
              f"{'OK' if lv['ok'] else 'PRZEKROCZONA'}")
    print(f"\nRazem: {result['totals']}")
    print(f"Wierszy z Pi: {len(mon)}, throttling: {throttled or 'brak'}")
    print(f"Zapisano {out}")


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8')  # polskie znaki w konsoli Windows
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    main(sys.argv[1])
