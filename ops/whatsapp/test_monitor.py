import unittest
from monitor import transition, issues


class MonitorTest(unittest.TestCase):
    def test_incident(self):
        first = transition({}, ['ai'], 'one')
        self.assertEqual(first['key'], 'one')
        self.assertEqual(first, transition(first, ['ai'], 'two'))
        recorded = dict(first, task='123')
        self.assertEqual(recorded, transition(recorded, ['ai'], 'three'))
        self.assertEqual(transition(recorded, [], 'four'), {})
        self.assertEqual(transition({}, ['ai'], 'five')['key'], 'five')

    def test_health(self):
        healthy = {name: True for name in issues}
        from monitor import failures
        self.assertEqual(failures(healthy), [])
        for name in issues:
            self.assertEqual(failures({**healthy, name: False}), [name])
        self.assertEqual(failures({}), list(issues))
