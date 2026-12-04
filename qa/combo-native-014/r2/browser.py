"""Real WP/WC HTTP runner, only disposable GitHub-hosted QA. Not run locally."""
import os, subprocess
from playwright.sync_api import sync_playwright
assert os.environ.get('GITHUB_ACTIONS')=='true' and os.environ.get('RUNNER_ENVIRONMENT')=='github-hosted'
BASE='http://combo-qa.invalid';PAGE=BASE+'/wp-admin/admin.php?page=combo-qo-native-qa';AJAX=BASE+'/wp-admin/admin-ajax.php'
VIEWPORTS=((390,844),(768,1024),(1440,900))
CASES_PER_VIEWPORT=18
count=0
def ck(label,ok):
 global count
 assert ok,label
 count+=1;print('PASS',label,flush=True)
with sync_playwright() as p:
 b=p.chromium.launch(executable_path=os.environ['QA_CHROME'],headless=True,args=['--no-sandbox','--disable-dev-shm-usage','--no-proxy-server'])
 for w,h in VIEWPORTS:
  before=count
  subprocess.run(['php8.3','-r','require getenv("QA_WP_ROOT")."/wp-load.php"; $u=get_user_by("login","qa_admin"); delete_transient("sangit_combo_qa_".hash("sha256",(string)$u->ID));'],check=True)
  c=b.new_context(viewport={'width':w,'height':h});pg=c.new_page();errors=[];modules=[];actions=[]
  pg.on('pageerror',lambda e:errors.append(str(e)))
  def route(r):
   if r.request.url.startswith(BASE+'/') or r.request.url.startswith('data:'):r.continue_()
   else:r.abort()
  pg.route('**/*',route)
  pg.on('request',lambda r:actions.append(r.post_data or '') if r.url==AJAX else None)
  pg.on('response',lambda r:modules.append(r.url) if r.status==200 and r.url.endswith('.js') else None)
  def n(action):return sum(action in s for s in actions)
  def fill_legacy():
   pg.locator('input[name=name]').fill('QA only');pg.locator('input[name=phone]').fill('0000000000');pg.locator('textarea[name=address]').fill('QA fixture only');pg.locator('select[name=state]').select_option('DLK')
  def open_(id):pg.locator(f'#qa-{id}').click();pg.locator('#sangit-qo').wait_for(state='visible')
  pg.goto(BASE+'/wp-login.php');pg.locator('#user_login').fill('qa_admin');pg.locator('#user_pass').fill('qa-disposable-password');pg.locator('#wp-submit').click();pg.wait_for_load_state()
  r=pg.goto(PAGE);ck(f'{w} no-store actual modal',r.status==200 and 'no-store' in r.headers.get('cache-control',''))
  open_(70538);fill_legacy();pg.wait_for_function('document.querySelector("[data-qo=total]").textContent==="legacy total"')
  ck(f'{w} OFF no host or module',pg.locator('[data-combo-host]').count()==0 and not any('quick-order-preview.js' in x for x in modules) and n('sangit_combo_preview_qa')==0)
  pg.evaluate('document.querySelector("form.qo-card").requestSubmit()');pg.locator('.qo-err').get_by_text('QA trap: no order').wait_for();ck(f'{w} OFF legacy reaches noncommit trap',n('sangit_qo_place')==1)
  pg.goto(PAGE+'&pilot=1');open_(70538);fill_legacy();pg.locator('.qo-x').click();open_(70538)
  toggle=pg.locator('[data-combo-toggle]');toggle.wait_for(state='visible');toggle.click();loc=lambda k:pg.locator('[data-combo-slot] [data-preview="'+k+'"]')
  ck(f'{w} actual modules',all(any(x.endswith(f) for x in modules) for f in ['quick-order-preview.js','qa-transport.js','panel.js','preview.js']))
  ck(f'{w} legacy pay hidden',not pg.locator('.qo-submit').is_visible() and not pg.locator('.qo-pay').is_visible())
  loc('pipe_m').fill('3');loc('wire_m').fill('15');loc('bracket').check();loc('extra').check();loc('calculate').click();loc('result').get_by_text('8.840.000 đ',exact=True).wait_for();ck(f'{w} real HTTP preview QC',n('sangit_combo_preview_qa')==1)
  old=n('sangit_qo_place');pg.evaluate('document.querySelector("form.qo-card").requestSubmit()');pg.wait_for_timeout(200);ck(f'{w} actual submit guard',n('sangit_qo_place')==old)
  pg.locator('[data-qo-step="1"]').click();ck(f'{w} quantity sync',loc('qty').input_value()=='2' and loc('result').inner_text()=='')
  pg.locator('input[name=install]').uncheck();ck(f'{w} install sync',not loc('materials').is_visible());pg.locator('input[name=install]').check()
  pg.locator('select[name=state]').select_option('OTHER');ck(f'{w} area invalidates preview',not toggle.is_visible() and pg.locator('.qo-submit').is_visible())
  pg.locator('select[name=state]').select_option('DLK');pg.locator('.qo-x').click();open_(70540);toggle.click();ck(f'{w} GC profile',loc('pipe_id').input_value()=='104')
  loc('pipe_m').fill('3');loc('wire_m').fill('15');loc('bracket').check();loc('extra').check();loc('calculate').click();loc('result').get_by_text('12.930.000 đ',exact=True).wait_for();ck(f'{w} real HTTP preview GC',n('sangit_combo_preview_qa')==2)
  ck(f'{w} no horizontal overflow',pg.evaluate('document.documentElement.scrollWidth<=innerWidth && document.querySelector("#sangit-qo").scrollWidth<=innerWidth'))
  toggle.click();ck(f'{w} legacy restored',pg.locator('.qo-submit').is_visible());pg.evaluate('document.querySelector("form.qo-card").requestSubmit()');pg.locator('.qo-err').get_by_text('QA trap: no order').wait_for();ck(f'{w} restore reaches trap',n('sangit_qo_place')==old+1)
  pg.keyboard.press('Escape');ck(f'{w} close and focus',pg.locator('#sangit-qo').is_hidden() and pg.locator('#qa-70540').evaluate('(e)=>document.activeElement===e'))
  pg.goto(PAGE+'&pilot=1&module=missing');open_(70538);pg.wait_for_timeout(500);ck(f'{w} import failure leaves legacy usable',not toggle.is_visible() and pg.locator('.qo-submit').is_visible())
  ck(f'{w} no JS exception',not errors);c.close()
  if count-before != CASES_PER_VIEWPORT:
   raise AssertionError(f'{w} unexpected coverage: {count-before} != {CASES_PER_VIEWPORT}')
 b.close()
if count != len(VIEWPORTS)*CASES_PER_VIEWPORT:
 raise AssertionError(f'unexpected total coverage: {count}')
print(f'NATIVE QUICK ORDER HTTP {count} PASS / 0 FAIL (disposable WP/WC, actual legacy modal, synthetic catalog/legacy quote/order trap)')
