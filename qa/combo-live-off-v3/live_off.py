"""Read-only production UI smoke. All POSTs intercepted, quote is synthetic."""
import json
import os
import re
import sys
import time
from urllib.parse import urlsplit, parse_qsl

BASE = 'https://sangit.vn'
TARGETS = {
    '70538': '/cua-hang/may-lanh-casper-primeair-inverter-1-5-hp-qc-12iu36a.html',
    '70540': '/cua-hang/may-lanh-casper-inverter-2-hp-gc-18is33.html',
}
CATEGORY = '/danh-muc/dien-lanh/may-lanh.html'
VIEWS = ((390, 844), (768, 1024), (1440, 900))
STATIC = re.compile(r'^/(?:wp-content|wp-includes)/[^?#]+\.(?:css|js|mjs|png|jpe?g|webp|avif|gif|svg|ico|woff2?|ttf|otf)$', re.I)
COMBO = re.compile(r'combo-preview|quick-order-preview|sangit_combo_preview', re.I)

def allow_get(method, url):
    u = urlsplit(url)
    if method not in ('GET', 'HEAD') or u.scheme != 'https' or u.netloc != 'sangit.vn':
        return False
    if u.path in TARGETS.values() or u.path == CATEGORY:
        return not u.query
    if not STATIC.fullmatch(u.path) or '%' in u.path or '..' in u.path or '\\' in u.path:
        return False
    return all(k == 'ver' for k, _ in parse_qsl(u.query, keep_blank_values=True))

def field(body, name):
    hits = re.findall(r'Content-Disposition: form-data; name="'+re.escape(name)+r'"\r?\n\r?\n([^\r\n]*)', body)
    return hits[0] if len(hits) == 1 else None

def is_quote(method, url, body, pid):
    return (method == 'POST' and url == BASE+'/wp-admin/admin-ajax.php'
            and field(body, 'action') == 'sangit_qo_quote'
            and field(body, 'product_id') == pid
            and field(body, 'qty') in ('1','2'))

def selftest():
    u = BASE+TARGETS['70538']
    assert allow_get('GET', u)
    assert not allow_get('POST', u)
    assert not allow_get('GET', u+'?add-to-cart=70538')
    assert not allow_get('GET', BASE+'/wp-admin/admin-ajax.php')
    assert not allow_get('GET', 'https://sangit.vn.evil.invalid/wp-content/x.js')
    assert allow_get('GET', BASE+'/wp-content/themes/x.js?ver=1')
    assert not allow_get('GET', BASE+'/wp-content/themes/x.js?action=order')
    assert not allow_get('GET', BASE+'/wp-content/%2e%2e/wp-admin/x.js')
    body = 'Content-Disposition: form-data; name="action"\r\n\r\nsangit_qo_quote\r\nContent-Disposition: form-data; name="product_id"\r\n\r\n70538\r\nContent-Disposition: form-data; name="qty"\r\n\r\n1\r\n'
    assert is_quote('POST', BASE+'/wp-admin/admin-ajax.php', body, '70538')
    assert not is_quote('POST', BASE+'/wp-admin/admin-ajax.php', body.replace('sangit_qo_quote','sangit_qo_place'), '70538')
    assert not is_quote('POST', BASE+'/wp-admin/admin-ajax.php', body, '70540')
    assert not is_quote('POST', BASE+'/wp-admin/admin-ajax.php', body+body, '70538')
    assert allow_get('GET', BASE+CATEGORY)
    assert not allow_get('GET', BASE+CATEGORY+'?add-to-cart=70538')
    assert not allow_get('POST', BASE+CATEGORY)
    print('PASS 15 route guard assertions', flush=True)

def run():
    assert os.environ.get('GITHUB_ACTIONS') == 'true'
    assert os.environ.get('RUNNER_ENVIRONMENT') == 'github-hosted'
    assert os.environ.get('GITHUB_REF') == 'refs/heads/qa/combo-wp-preview-native-20261204'
    from playwright.sync_api import sync_playwright, expect
    count = 0
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=os.environ['QA_CHROME'],headless=True,args=['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking'])
        for pid, path in TARGETS.items():
            for width, height in VIEWS:
                ctx = browser.new_context(viewport={'width':width,'height':height}, service_workers='block', accept_downloads=False)
                quotes=[]; combo=[]; place=[]
                pending=0; closing=False; route_errors=[]
                def guarded_request(route):
                    r=route.request; body=r.post_data or ''
                    if COMBO.search(r.url): combo.append(r.url); route.abort(); return
                    if r.method not in ('GET','HEAD'):
                        if 'sangit_qo_place' in body: place.append(True)
                        if is_quote(r.method,r.url,body,pid):
                            quotes.append(field(body,'qty'))
                            route.fulfill(status=200,content_type='application/json',body=json.dumps({'success':True,'data':{'subtotal':'QA subtotal','shipping':'QA shipping','total':'QA total '+quotes[-1]}})); return
                        route.abort(); return
                    if not allow_get(r.method,r.url): route.abort(); return
                    # Do not follow redirects into unapproved URLs or methods.
                    result=route.fetch(max_redirects=0, max_retries=0, timeout=20000)
                    try:
                        if 300 <= result.status < 400: route.abort(); return
                        route.fulfill(response=result)
                    finally:
                        result.dispose()
                def guard(route):
                    nonlocal pending
                    pending += 1
                    try:
                        if closing:
                            route.abort()
                        else:
                            guarded_request(route)
                    except Exception as exc:
                        # Do not print Playwright exception messages containing request headers.
                        if not closing:
                            route_errors.append(type(exc).__name__)
                        try: route.abort()
                        except Exception: pass
                    finally:
                        pending -= 1
                ctx.route('**/*', guard)
                ctx.route_web_socket('**/*', lambda ws: ws.close())
                # No submit event may reach the page handler, even if a UI control regresses.
                ctx.add_init_script("""window.addEventListener('submit', e => { e.preventDefault(); e.stopImmediatePropagation(); window.__qaSubmit=(window.__qaSubmit||0)+1; }, true);""")
                page=ctx.new_page()
                response=page.goto(BASE+path,wait_until='domcontentloaded',timeout=45000)
                assert response and response.status==200 and page.url==BASE+path
                # Product detail uses a native Woo submit control. Inspect only, never click.
                detail_buy=page.locator('form.cart button.sangit-buy-now:visible').first
                expect(detail_buy).to_be_visible(timeout=15000)
                expect(detail_buy).to_have_attribute('type','submit')
                expect(detail_buy).to_have_attribute('name','add-to-cart')
                expect(detail_buy).to_have_attribute('value',pid)
                assert page.locator('[data-combo-host],[data-combo-panel],[data-combo-toggle]').count()==0
                assert not quotes and not place and not combo and not page.evaluate('window.__qaSubmit||0')
                print(f'DETAIL PASS {pid} {width}x{height}: native checkout button, not submitted',flush=True)
                # Modal belongs to the product loop; both exact SKUs present on canonical category.
                response=page.goto(BASE+CATEGORY,wait_until='domcontentloaded',timeout=45000)
                assert response and response.status==200 and page.url==BASE+CATEGORY
                sheet=page.locator('#sangit-qo'); expect(sheet).to_have_count(1); expect(sheet).to_be_hidden()
                opener=page.locator('button.sqd-buy-now[data-sqd-buy="'+pid+'"]:visible').first
                print(f'LOOP {pid} {width}x{height}: matching buttons={page.locator("[data-sqd-buy="+chr(34)+pid+chr(34)+"]").count()}',flush=True)
                expect(opener).to_be_visible(timeout=15000)
                expect(opener).to_have_attribute('type','button')
                opener.click(); expect(sheet).to_be_visible(); expect(sheet.locator('.qo-x')).to_be_focused()
                expect(sheet.locator('#sangit-qo-title')).to_have_text(opener.get_attribute('data-name'))
                expect(sheet.locator('output')).to_have_text('1'); expect(sheet.locator('[data-qo="total"]')).to_have_text('QA total 1')
                assert quotes == ['1'], quotes
                max_qty=int(opener.get_attribute('data-max') or '20') or 20
                if max_qty < 2: raise AssertionError('stock prevents two-unit smoke')
                sheet.locator('[data-qo-step="1"]').click(); expect(sheet.locator('output')).to_have_text('2')
                expect(sheet.locator('[data-qo="total"]')).to_have_text('QA total 2')
                assert quotes[-1:] == ['2'], quotes
                expect(sheet.locator('.qo-submit')).to_be_visible(); expect(sheet.locator('.qo-pay')).to_be_visible()
                assert page.locator('[data-combo-host],[data-combo-panel],[data-combo-toggle]').count()==0
                assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
                page.keyboard.press('Escape'); expect(sheet).to_be_hidden(); expect(opener).to_be_focused()
                opener.click(); expect(sheet).to_be_visible(); expect(sheet.locator('output')).to_have_text('1')
                expect(sheet.locator('[data-qo="total"]')).to_have_text('QA total 1')
                sheet.locator('.qo-x').click(); expect(sheet).to_be_hidden(); expect(opener).to_be_focused()
                assert not combo and not place and not page.evaluate('window.__qaSubmit||0')
                # Stop admitting requests while keeping the intercept installed.
                # Pump Playwright's event loop until all admitted handlers finish.
                closing=True
                deadline=time.monotonic()+30
                while pending and time.monotonic()<deadline:
                    page.wait_for_timeout(100)
                assert pending==0, 'route drain deadline'
                assert not route_errors, 'route handler errors: '+','.join(route_errors)
                assert not combo and not place and not page.evaluate('window.__qaSubmit||0')
                ctx.close()
                count+=1; print(f'PASS {pid} {width}x{height}: public modal, mocked quote, no submit, OFF, routes drained',flush=True)
        browser.close()
    assert count==6
    print('LIVE OFF 6/6 DETAIL + 6/6 LOOP MODAL PASS (synthetic quote; no production POST)',flush=True)

if __name__=='__main__':
    selftest()
    if '--selftest' not in sys.argv: run()
