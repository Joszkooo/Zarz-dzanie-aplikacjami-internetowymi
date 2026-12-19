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
