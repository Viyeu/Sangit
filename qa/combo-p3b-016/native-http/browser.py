"""Disposable native WordPress HTTP and exact-render-only Quick Order tests."""
import os,sys,json
from urllib.parse import urlencode,urlsplit
from playwright.sync_api import sync_playwright,expect
assert os.environ.get('GITHUB_ACTIONS')=='true' and os.environ.get('RUNNER_ENVIRONMENT')=='github-hosted'
mode=sys.argv[1]
assert mode in ('off','nocache','on')
BASE='http://combo-qa.invalid'
PAGE=BASE+'/wp-admin/admin.php?page=combo-p3b-http-qa'
AJAX=BASE+'/wp-admin/admin-ajax.php'
ACT='sangit_combo_admin_preview'
count=0
def ck(label,ok):
 global count
 assert ok,label
 count+=1
 print('PASS',mode,label,flush=True)
def wire(nonce,pid='70538',**over):
 fields={'action':ACT,'nonce':nonce,'product_id':pid,'qty':'1','install':'1','pipe_id':'103' if pid=='70538' else '104','pipe_m':'3','wire_m':'15','bracket':'1','extra':'1'}
 fields.update(over)
 return urlencode(fields)
def post(ctx,body,ctype='application/x-www-form-urlencoded;charset=UTF-8'):
 return ctx.request.post(AJAX,data=body,headers={'Content-Type':ctype},max_redirects=0,timeout=15000)
def private(r):
 return 'no-store' in r.headers.get('cache-control','') and 'private' in r.headers.get('cache-control','') and r.headers.get('x-content-type-options','')=='nosniff'
def quote_ok(r,amount):
 q=r.json()['data']
 return r.status==200 and private(r) and q['estimate_only'] is True and q['payment_authorized'] is False and q['shipping_known'] is False and q['total'] is None and q['subtotal_before_shipping']==amount
with sync_playwright() as p:
 b=p.chromium.launch(executable_path=os.environ['QA_CHROME'],headless=True,args=['--no-sandbox','--disable-dev-shm-usage','--no-proxy-server'])
 def session(user=None,pw=None,width=390,height=844):
  c=b.new_context(viewport={'width':width,'height':height},service_workers='block',accept_downloads=False)
  c.route('**/*',lambda r:r.continue_() if r.request.url.startswith(BASE+'/') else r.abort())
  c.route_web_socket('**/*',lambda s:s.close())
  pg=c.new_page()
  if user:
   pg.goto(BASE+'/wp-login.php')
   pg.locator('#user_login').fill(user);pg.locator('#user_pass').fill(pw)
   # Require the login POST response and completed authenticated redirect before any goto.
   with pg.expect_response(lambda r:r.request.method=='POST' and urlsplit(r.url).path=='/wp-login.php',timeout=20000) as logged:
    pg.locator('#wp-submit').click()
   assert logged.value.status in (302,303),'fixture login not accepted'
   if user=='qa_admin':
    pg.wait_for_url(lambda u:u.startswith(BASE+'/wp-admin/'),wait_until='domcontentloaded',timeout=20000)
   else:
    # WooCommerce deliberately redirects subscribers away from wp-admin.
    pg.wait_for_url(lambda u:u.startswith(BASE+'/') and urlsplit(u).path!='/wp-login.php' and not urlsplit(u).path.startswith('/wp-admin/'),wait_until='domcontentloaded',timeout=20000)
   assert any(x['name'].startswith('wordpress_logged_in_') for x in c.cookies(BASE)),'fixture login cookie absent'
  return c,pg
 admin,pg=session('qa_admin','qa-disposable-password')
 page=pg.goto(PAGE)
 ck('admin page HTTP200',page.status==200 and pg.url==PAGE)
 ck('native page no-store','no-store' in page.headers.get('cache-control',''))
 guest,gp=session()
 ck('anonymous AJAX route absent',post(guest,wire('bad')).status==400)
 guest.close()
 if mode=='off':
  ck('OFF no host/config',pg.locator('[data-combo-host],#sangit-p3b-config').count()==0)
  ck('OFF authenticated hook absent',post(admin,wire('bad')).status==400)
  pg.locator('#qa-70538').click()
  ck('OFF legacy usable',pg.locator('.qo-submit').is_visible() and pg.locator('[data-combo-host]').count()==0)
 elif mode=='nocache':
  ck('no backend no host/config',pg.locator('[data-combo-host],#sangit-p3b-config').count()==0)
  nonce=json.loads(pg.locator('#qa-nonce').text_content())
  r=post(admin,wire(nonce))
  ck('native no backend 503',r.status==503 and private(r) and r.json()['data']['code']=='preview_unavailable')
 else:
  cfg=json.loads(pg.locator('#sangit-p3b-config').text_content());nonce=cfg['endpoint']['nonce']
  ck('authenticated bundle same-origin',cfg['endpoint']['url']==AJAX and bool(nonce))
  ck('bundle cache-control private no-store','private' in page.headers.get('cache-control','') and 'no-store' in page.headers.get('cache-control',''))
  sub,sp=session('qa_combo_subscriber','fixture-only-password')
  r=post(sub,wire(nonce))
  ck('subscriber denied real capability',r.status==403 and private(r))
  sub.close()
  for label,status,body,ctype in [
   ('wrong nonce',403,wire('bad'),'application/x-www-form-urlencoded'),
   ('unknown SKU',400,wire(nonce,'70539'),'application/x-www-form-urlencoded'),
   ('duplicate field',400,wire(nonce)+'&qty=2','application/x-www-form-urlencoded'),
   ('injected price',400,wire(nonce)+'&price=1','application/x-www-form-urlencoded'),
   ('malformed encoding',400,wire(nonce).replace('extra=1','extra=%ZZ'),'application/x-www-form-urlencoded'),
   ('oversize',413,wire(nonce)+'&extra='+'x'*2048,'application/x-www-form-urlencoded'),
   ('wrong media',415,wire(nonce),'text/plain')]:
   # WP admin-ajax must first resolve action; explicit query action for wrong media.
   r=admin.request.post(AJAX+'?action='+ACT,data=body,headers={'Content-Type':ctype},max_redirects=0,timeout=15000)
   ck(label,r.status==status and private(r))
  r=admin.request.get(AJAX+'?action='+ACT,max_redirects=0)
  ck('GET rejected',r.status==405 and private(r))
  r=post(admin,wire(nonce))
  ck('native Woo/catalog QC quote',quote_ok(r,8840000))
  r=post(admin,wire(nonce))
  ck('cross HTTP request rate limit',r.status==429 and private(r))
  pg.wait_for_timeout(2200)
  ck('TTL restores GC quote',quote_ok(post(admin,wire(nonce,'70540')),12930000))
  admin.close()
  for w,h in ((390,844),(768,1024),(1440,900)):
   c,pg=session('qa_admin','qa-disposable-password',w,h)
   errors=[];actions=[];modules=[]
   pg.on('pageerror',lambda e:errors.append(type(e).__name__))
   pg.on('request',lambda r:actions.append(r.post_data or '') if r.url==AJAX else None)
   pg.on('response',lambda r:modules.append(r.url) if r.status==200 and r.url.endswith('.js') else None)
   def n(a):return sum(a in x for x in actions)
   def field(k):return pg.locator('[data-combo-slot] [data-preview="'+k+'"]')
   toggle=pg.locator('[data-combo-toggle]')
   def open_(pid):
    pg.locator('#qa-'+pid).click();expect(pg.locator('#sangit-qo')).to_be_visible()
    expect(toggle).to_be_visible(timeout=15000)
   pg.goto(PAGE)
   ck(f'{w} lazy module not loaded',not any('admin-lifecycle.js' in x for x in modules))
   open_('70538')
   pg.locator('input[name=name]').fill('QA only')
   pg.locator('input[name=phone]').fill('0000000000')
   # Address invalidates, so close/reopen under the synthetic approved area.
   pg.locator('textarea[name=address]').fill('QA fixture only')
   pg.locator('.qo-x').click();open_('70538')
   toggle.click()
   ck(f'{w} payment and submit hidden',not pg.locator('.qo-submit').is_visible() and not pg.locator('.qo-pay').is_visible())
   field('pipe_m').fill('3');field('wire_m').fill('15');field('bracket').check();field('extra').check()
   pg.wait_for_timeout(2200)
   field('calculate').click()
   field('result').get_by_text('8.840.000 đ',exact=True).wait_for(timeout=15000)
   ck(f'{w} native UI QC quote',n(ACT)==1)
   ck(f'{w} actual module graph',all(any(x.endswith(m) for x in modules) for m in ['admin-lifecycle.js','admin-transport.js','quick-order-preview.js','panel.js','preview.js']))
   old=n('sangit_qo_place')
   pg.evaluate('document.querySelector("form.qo-card").requestSubmit()')
   pg.wait_for_timeout(200)
   ck(f'{w} submit blocked',n('sangit_qo_place')==old)
   pg.locator('[data-qo-step="1"]').click()
   ck(f'{w} quantity sync',field('qty').input_value()=='2' and field('result').inner_text()=='')
   pg.locator('input[name=install]').uncheck();ck(f'{w} install sync',not field('materials').is_visible())
   pg.locator('input[name=install]').check()
   pg.locator('select[name=state]').select_option('OTHER')
   ck(f'{w} region invalidates',not toggle.is_visible() and pg.locator('.qo-submit').is_visible())
   pg.locator('select[name=state]').select_option('DLK')
   pg.locator('.qo-x').click();open_('70540');toggle.click()
   ck(f'{w} GC profile',field('pipe_id').input_value()=='104')
   field('pipe_m').fill('3');field('wire_m').fill('15');field('bracket').check();field('extra').check()
   pg.wait_for_timeout(2200)
   field('calculate').click();field('result').get_by_text('12.930.000 đ',exact=True).wait_for(timeout=15000)
   ck(f'{w} native UI GC quote',n(ACT)==2)
   ck(f'{w} no horizontal overflow',pg.evaluate('document.documentElement.scrollWidth<=innerWidth && document.querySelector("#sangit-qo").scrollWidth<=innerWidth'))
   toggle.click()
   ck(f'{w} restore legacy submit',pg.locator('.qo-submit').is_visible())
   pg.evaluate('document.querySelector("form.qo-card").requestSubmit()')
   pg.locator('.qo-err').get_by_text('QA trap: no order').wait_for(timeout=10000)
   ck(f'{w} legacy trap only',n('sangit_qo_place')==old+1)
   pg.keyboard.press('Escape')
   ck(f'{w} focus restore',pg.locator('#sangit-qo').is_hidden() and pg.locator('#qa-70540').evaluate('(e)=>document.activeElement===e'))
   ck(f'{w} no JS error',not errors)
   c.close()
 if mode!='on':admin.close()
 b.close()
expected={'off':6,'nocache':5,'on':62}[mode]
assert count==expected,(count,expected)
print(f'NATIVE HTTP {mode.upper()} {count} PASS / 0 FAIL',flush=True)
