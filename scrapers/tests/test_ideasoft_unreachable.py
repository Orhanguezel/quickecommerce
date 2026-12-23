"""An unreachable source must stop early and must not keep loading the fallback host."""
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
try:
    import ideasoft_scraper as scraper
except ModuleNotFoundError as exc:
    raise unittest.SkipTest(str(exc)) from exc


class UnreachableSourceTest(unittest.TestCase):
    def setUp(self):
        for name, value in {
            'SCRAPER_URL': 'http://primary.invalid', 'SCRAPER_API_KEY': 'x',
            'SCRAPER_FALLBACK_URL': 'http://fallback.invalid', 'SCRAPER_FALLBACK_API_KEY': 'x',
            '_fallback_failures': 0,
        }.items():
            self.enterContext(patch.object(scraper, name, value))
        self.urls = [f'https://shop.invalid/p{i}' for i in range(20)]
        self.enterContext(patch.object(scraper, 'discover_product_urls', return_value=self.urls))
        product = {'name': 'x', 'original_price': 1, 'available': True}
        self.enterContext(patch.object(scraper, 'parse_product', return_value=product))

    def run_source(self, endpoint):
        calls = []

        def fake(base, key, payload):
            calls.append(base)
            return endpoint(base, payload['url'])

        with tempfile.TemporaryDirectory() as directory, patch.object(scraper, '_scrape_endpoint', side_effect=fake):
            path = os.path.join(directory, 'out.json')
            try:
                scraper.run('https://shop.invalid', path, 'x', 'x', delay=0)
                code = 0
            except SystemExit as exc:
                code = exc.code
            data = json.loads(Path(path).read_text()) if os.path.exists(path) else None
        return code, calls, data

    def test_dead_source_stops_and_spares_the_fallback(self):
        code, calls, data = self.run_source(lambda base, url: (None, 'timed out'))
        self.assertEqual((code, data), (75, None))
        self.assertEqual(calls.count('http://primary.invalid'), 5)
        self.assertEqual(calls.count('http://fallback.invalid'), 3)

    def test_scattered_failures_do_not_stop_the_run(self):
        bad = set(self.urls[::3])
        ok = {'success': True, 'status_code': 200, 'html': '<p>x</p>'}
        code, _, data = self.run_source(lambda base, url: (None, 'timed out') if url in bad else (ok, None))
        self.assertEqual((code, len(data)), (0, 13))


if __name__ == '__main__':
    unittest.main()
