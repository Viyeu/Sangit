import json, pathlib, sys
from playwright.sync_api import sync_playwright
base=pathlib.Path(__file__).parent
html=pathlib.Path(sys.argv[1]).read_text()
js=(base/'internal-link-admin.js').read_text()
css=(base/'internal-link-preview.css').read_text()
rows=[]
ids=[71561,71211,71249,71294,71080,70869,70383,70380,70426,71152,71801,71604]
for i,ident in enumerate(ids):
    rows.append({'source':f'post:{ident}','target':'page:47191','decision':'EXISTING','observed_scopes':{'stored':1,'rendered':0,'navigation':0},'alias_observed':False})
    if i<11: rows.append({'source':f'post:{ident}','target':'product:70527','decision':'BLOCKED_EVIDENCE','observed_scopes':{'stored':0,'rendered':0,'navigation':0},'alias_observed':False})
data={'status':'preview','read_only':True,'candidate_count':0,'absence_verified':False,'rendered_graph_verified':False,'orphan_status_available':False,'scope':'fixed_pilot_current_stored_only','live_audit_verified':False,'alias_verified':False,'source_count':12,'target_count':14,'pair_count':23,'native_dom_available':True,'sources':{'attempted':12,'accepted':0,'skipped':0,'blocked':12},'decisions':{'EXISTING':12,'EXISTING_ALIAS':0,'REVIEW_CONTEXT':0,'BLOCKED_EVIDENCE':11,'SKIP':0},'rows':rows}
data['titles']={**{f'post:{i}':f'Bài hướng dẫn {i}' for i in ids},'page:47191':'Dịch vụ điện lạnh','product:70527':'Máy lạnh FTKB25ZVMV'}
data['titles']['post:71561']='Tiêu đề <img src=x onerror=alert(1)>'
for r in rows:r['reason']='observed_body_href' if r['decision']=='EXISTING' else 'metadata_or_route'
n=0
def check(v,label):
    global n
    assert v,label
    n+=1
    print('PASS',label,flush=True)
with sync_playwright() as p:
    browser=p.chromium.launch(channel='chrome',headless=True)
    for width in [320,390,768,1440]:
        page=browser.new_page(viewport={'width':width,'height':900})
        calls=[]; mode=['valid']; pending=[]
        def route(r):
            if r.request.url=='https://qa.invalid/wp-admin/admin.php':
                return r.fulfill(content_type='text/html; charset=utf-8',body='<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>body{font:14px sans-serif;margin:12px}button{font:inherit}'+css+'</style>'+html+'<script>'+js+'</script>')
            if r.request.url!='https://qa.invalid/wp-admin/admin-post.php':return r.abort()
            calls.append((r.request.method,r.request.post_data))
            if mode[0]=='hold':pending.append(r);return
            body=json.loads(json.dumps(data))
            if mode[0]=='legacy':
                del body['titles']
                for row in body['rows']:del row['reason']
            if mode[0]=='reason':body['rows'][0]['reason']='existing_model_not_verified'
            if mode[0]=='titles':del body['titles']['post:71561']
            if mode[0]=='fake':body['candidate_count']=1
            if mode[0]=='xss':body['rows'][0]['source']='<img src=x onerror=alert(1)>'
            if mode[0]=='duplicate':body['rows'][1]=body['rows'][0]
            if mode[0]=='scope':body['rows'][0]['observed_scopes']['rendered']=1
            if mode[0]=='counts':body['decisions']['EXISTING']=99
            if mode[0]=='403':return r.fulfill(status=403,content_type='application/json',body='{}')
            return r.fulfill(content_type='application/json',body=json.dumps({'success':True,'data':body}))
        page.route('**/*',route);page.goto('https://qa.invalid/wp-admin/admin.php')
        start=page.locator('[data-ailp-start]');stop=page.locator('[data-ailp-stop]');status=page.locator('[data-ailp-status]')
        check(len(calls)==0,f'{width} no automatic fetch')
        check(start.bounding_box()['height']>=44,f'{width} tap target')
        start.click();page.wait_for_function("document.querySelectorAll('.ailp-rows li').length===6")
        check(len(calls)==1 and calls[0]==('POST','action=aiseos_internal_link_preview&_wpnonce=qa-nonce'),f'{width} strict POST')
        check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width} no page overflow')
        check(page.locator('.ailp-stat').count()==6,f'{width} summary')
        check('Đã đối chiếu' in status.inner_text(),f'{width} success '+repr(status.inner_text()))
        check(page.locator('.ailp-count').inner_text()=='6/23 cặp',f'{width} compact default')
        check('Tiêu đề <img src=x onerror=alert(1)>' in page.locator('.ailp-rows').inner_text() and page.locator('.ailp-rows img').count()==0,f'{width} title escaped')
        check('chưa xác minh đích live' in page.locator('.ailp-reason').first.inner_text(),f'{width} exact reason')
        check(all(b['height']>=44 for b in [x.bounding_box() for x in page.locator('.ailp-stat').all()]),f'{width} filter tap sizes')
        page.locator('[data-filter=BLOCKED_EVIDENCE]').click()
        check(page.locator('.ailp-count').inner_text()=='6/11 cặp' and page.locator('[data-filter=BLOCKED_EVIDENCE]').get_attribute('aria-pressed')=='true',f'{width} filter')
        page.locator('.ailp-more').click()
        check(page.locator('.ailp-rows li').count()==11 and page.locator('.ailp-more').is_hidden(),f'{width} expand')
        page.locator('.ailp-collapse').click()
        check(page.locator('.ailp-rows li').count()==6,f'{width} collapse')
        page.locator('[data-filter=EXISTING_ALIAS]').click()
        check(page.locator('.ailp-rows li').count()==0 and 'Không có kết quả' in page.locator('.ailp-count').inner_text(),f'{width} empty filter')
        page.locator('[data-filter=ALL]').click()
        check(page.locator('.ailp-rows li').count()==6 and len(calls)==1,f'{width} local filter no requests')
        mode[0]='legacy';start.click();page.wait_for_function("!document.querySelector('[data-ailp-start]').disabled")
        check('Bài #71561' in page.locator('.ailp-rows').inner_text() and page.locator('.ailp-rows li').count()==6,f'{width} old server fallback')
        for bad in ['fake','xss','duplicate','scope','counts','403','reason','titles']:
            mode[0]=bad;start.click();page.wait_for_function("!document.querySelector('[data-ailp-start]').disabled")
            check(page.locator('.ailp-rows').count()==0 and 'Không đủ bằng chứng' in status.inner_text(),f'{width} reject {bad}')
        mode[0]='hold';start.click();page.wait_for_function("document.querySelector('[data-ailp-start]').disabled")
        stop.click()
        check('Đã dừng chờ' in status.inner_text() and start.is_enabled(),f'{width} cancel')
        mode[0]='valid';start.click();page.wait_for_function("document.querySelectorAll('.ailp-rows li').length===6")
        check('Đã đối chiếu' in status.inner_text(),f'{width} retry')
        page.evaluate("document.querySelector('#aiseos-internal-link-preview').dataset.endpoint='https://evil.invalid/wp-admin/admin-post.php'")
        prev=len(calls);start.click()
        check('Endpoint không hợp lệ' in status.inner_text() and len(calls)==prev,f'{width} cross-origin denied')
        page.close()
    browser.close()
print(f'P2C BROWSER {n}/{n}',flush=True)
