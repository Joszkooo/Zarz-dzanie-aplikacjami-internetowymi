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
