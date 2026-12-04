"""Static contract test: ensure native browser suite's declared count is accurate."""
import ast
import unittest
from pathlib import Path

class Coverage(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tree=ast.parse(Path(__file__).with_name('browser.py').read_text())
        cls.values={n.targets[0].id:ast.literal_eval(n.value) for n in cls.tree.body
                    if isinstance(n,ast.Assign) and len(n.targets)==1
                    and isinstance(n.targets[0],ast.Name)
                    and n.targets[0].id in ('VIEWPORTS','CASES_PER_VIEWPORT')}
        cls.loops=[n for n in ast.walk(cls.tree) if isinstance(n,ast.For)
                   and isinstance(n.iter,ast.Name) and n.iter.id=='VIEWPORTS']
    def test_three_distinct_viewports(self):
        self.assertEqual(self.values['VIEWPORTS'],((390,844),(768,1024),(1440,900)))
    def test_assertions_in_loop(self):
        self.assertEqual(len(self.loops),1)
        calls=[n for n in ast.walk(self.loops[0]) if isinstance(n,ast.Call)
               and isinstance(n.func,ast.Name) and n.func.id=='ck']
        self.assertEqual(len(calls),self.values['CASES_PER_VIEWPORT'])
        self.assertEqual(len(calls)*len(self.values['VIEWPORTS']),54)
    def test_fail_closed_count_gates(self):
        comparisons=[ast.unparse(n) for n in ast.walk(self.tree) if isinstance(n,ast.Compare)]
        self.assertIn('count - before != CASES_PER_VIEWPORT',comparisons)
        self.assertIn('count != len(VIEWPORTS) * CASES_PER_VIEWPORT',comparisons)

if __name__=='__main__':unittest.main(verbosity=2)
