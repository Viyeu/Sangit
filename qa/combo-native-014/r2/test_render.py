import unittest
from importlib.util import spec_from_file_location,module_from_spec
from pathlib import Path
from unittest.mock import patch
spec=spec_from_file_location('render',Path(__file__).with_name('compile-render-only.py'));m=module_from_spec(spec);spec.loader.exec_module(m)
EL='function sangit_qo_eligible( $product ) { return true; }\n'
PAY='function sangit_qo_vietqr_available() { return false; }\n'
FOOT=m.FOOTER+'\n echo "QA modal";\n}, 40 );\n'
BASE='<?php\n'+EL+'/** Air conditioners default */\nfunction excluded() {}\n'+PAY+'/** Loop button: */\nfunction sangit_qo_ajax_place(){wc_create_order();}\n'+FOOT
class Tests(unittest.TestCase):
 def test_render_excludes_write_handler(self):
  r=m.extract_render(BASE);self.assertNotIn('wc_create_order',r);self.assertNotIn('function excluded',r);self.assertIn(FOOT,r)
 def test_eligibility_preserved(self):self.assertIn(EL,m.extract_render(BASE))
 def test_payment_preserved(self):self.assertIn(PAY,m.extract_render(BASE))
 def test_guard_present(self):self.assertTrue(m.extract_render(BASE).startswith(m.GUARD))
 def test_reject_source_mismatch(self):
  with self.assertRaisesRegex(ValueError,'source SHA'):m.compile_render(BASE)
 def test_reject_candidate_mismatch(self):
  with patch.object(m,'SOURCE_SHA',m.digest(BASE)),patch.object(m,'compile_source',return_value=BASE):
   with self.assertRaisesRegex(ValueError,'candidate SHA'):m.compile_render(BASE)
 def test_complete_hash_gate(self):
  with patch.object(m,'SOURCE_SHA',m.digest(BASE)),patch.object(m,'compile_source',return_value=BASE),patch.object(m,'CANDIDATE_SHA',m.digest(BASE)):
   self.assertEqual(m.compile_render(BASE),m.extract_render(BASE))
 def test_duplicate_anchor(self):
  with self.assertRaisesRegex(ValueError,'anchor drift'):m.extract_render(BASE.replace(EL,EL+EL))
 def test_footer_duplicate(self):
  with self.assertRaisesRegex(ValueError,'footer anchor'):m.extract_render(BASE+FOOT)
 def test_footer_trailing_code(self):
  with self.assertRaisesRegex(ValueError,'footer anchor'):m.extract_render(BASE+'echo 1;')
 def test_forbidden_symbols(self):
  for sym in ('wc_create_order','sangit_qo_ajax_place','sangit_qo_ajax_quote','wp_ajax_','->save(','->payment_complete(','update_post_meta','$wpdb','wc_reduce_stock_levels','require_once','include_once','eval('):
   with self.subTest(sym=sym),self.assertRaisesRegex(ValueError,'non-render symbol'):m.extract_render(BASE.replace('echo "QA modal";',f'/* {sym} */'))
 def test_extra_hook(self):
  with self.assertRaisesRegex(ValueError,'unexpected PHP hook'):m.extract_render(BASE.replace('echo "QA modal";','add_action("x",static function(){});'))
 def test_fixture_no_live_require(self):
  s=Path(__file__).with_name('fixture.php').read_text();self.assertNotIn('/legacy-quick-order.php',s);self.assertIn('/render-only-quick-order.php',s);self.assertNotIn('remove_action(',s);self.assertIn('function_exists($fn)',s)
if __name__=='__main__':unittest.main(verbosity=2)
