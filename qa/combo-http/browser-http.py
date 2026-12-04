import os, subprocess
from playwright.sync_api import sync_playwright
BASE='http://combo-qa.invalid'; ACTION='sangit_combo_preview_qa'
assert os.environ.get('GITHUB_ACTIONS')=='true' and os.environ.get('RUNNER_ENVIRONMENT')=='github-hosted'
count=0
def ck(label, ok):
 global count
 assert ok,label
 count+=1;print('PASS',label,flush=True)
def login(page,user,password):
 page.goto(BASE+'/wp-login.php')
 page.locator('#user_login').fill(user)
 page.locator('#user_pass').fill(password)
 page.locator('#wp-submit').click()
 page.wait_for_load_state()
with sync_playwright() as p:
 b=p.chromium.launch(executable_path=os.environ['QA_CHROME'],headless=True,args=['--no-sandbox','--disable-dev-shm-usage','--no-proxy-server'])
 anon=b.new_context();a=anon.request.post(BASE+'/wp-admin/admin-ajax.php',form={'action':ACTION});ck('anonymous action unavailable',a.status==400 and a.text().strip()=='0');anon.close()
 sub=b.new_context();sub.route('**/*',lambda r:r.continue_() if r.request.url.startswith(BASE+'/') else r.abort());pg=sub.new_page();login(pg,'combo_subscriber','synthetic-subscriber-only');ck('subscriber action denied',sub.request.post(BASE+'/wp-admin/admin-ajax.php',form={'action':ACTION}).status==403);sub.close()
 for w,h in [(390,844),(768,1024),(1440,900)]:
  subprocess.run(['php8.3','-r','require getenv("QA_WP_ROOT")."/wp-load.php"; $u=get_user_by("login","qa_admin"); delete_transient("sangit_combo_qa_".hash("sha256",(string)$u->ID));'],check=True)
  c=b.new_context(viewport={'width':w,'height':h});page=c.new_page();errors=[];modules=set();foreign=[]
  page.on('pageerror',lambda e:errors.append(str(e)))
  page.on('response',lambda r:modules.add(r.url.split('/')[-1]) if r.status==200 and r.url.endswith('.js') else None)
  def route(r):
   if r.request.url.startswith(BASE+'/'):r.continue_()
   else:foreign.append(r.request.url);r.abort()
  page.route('**/*',route)
  login(page,'qa_admin','qa-disposable-password')
  r=page.goto(BASE+'/wp-admin/admin.php?page=combo-http-qa');page.wait_for_function('window.qaReady===true');ck(f'{w} real login and no-store panel',r.status==200 and 'no-store' in r.headers.get('cache-control',''))
  ck(f'{w} native ES module fetch',{'panel.js','preview.js','qa-transport.js'}<=modules)
  cfg=page.evaluate('window.qaConfig');data=dict(action=ACTION,nonce=cfg['nonce'],product_id='70538',qty='1',install='1',pipe_id='103',pipe_m='3',wire_m='15',bracket='1',extra='1')
  r=c.request.post(cfg['url'],form={**data,'nonce':'wrong'});ck(f'{w} real nonce rejection',r.status==403)
  r=c.request.post(cfg['url'],form={**data,'price':'1'});ck(f'{w} forged price rejected',r.status==400)
  r=c.request.post(cfg['url'],form=data);ck(f'{w} HTTP exact price no-store',r.status==200 and r.json()['data']['subtotal_before_shipping']==8840000 and 'no-store' in r.headers.get('cache-control',''))
  def panel(idx):return page.locator('[data-combo-panel]').nth(idx)
  def fill(idx):
   loc=lambda k:panel(idx).locator(f'[data-preview="{k}"]')
   loc('install').check();loc('pipe_m').fill('3');loc('wire_m').fill('15');loc('bracket').check();loc('extra').check();loc('calculate').click();return loc
  loc=fill(0);loc('result').get_by_text('8.840.000 đ',exact=True).wait_for();ck(f'{w} QC quote rendered', 'chưa đặt hàng hoặc thanh toán' in loc('status').inner_text())
  page.locator('#switch').click();ck(f'{w} switch clears prior result',loc('result').inner_text()=='');loc=fill(1);loc('result').get_by_text('12.930.000 đ',exact=True).wait_for();ck(f'{w} GC profile and quote',loc('pipe_id').input_value()=='104')
  ck(f'{w} no overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'))
  page.locator('#close').click();page.locator('#close').click();ck(f'{w} close reopen resets',loc('result').inner_text()=='' and panel(1).is_visible())
  ck(f'{w} legacy fixture untouched',page.evaluate('submits===0 && new FormData(document.querySelector("#legacy")).get("qty")==="1"'))
  ck(f'{w} no JS errors',not errors)
  c.close()
 b.close()
print(f'HTTP BROWSER {count} PASS / 0 FAIL (synthetic local WP/WC; not production Quick Order)')
