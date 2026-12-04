import json, pathlib, sys
from playwright.sync_api import sync_playwright
base=pathlib.Path(__file__).parent
html=pathlib.Path(sys.argv[1]).read_text()
js=(base/'content-preview.js').read_text()
css=(base/'content-preview.css').read_text()
ids=[70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801]
rows=[dict(id=i,title='Bài viết '+str(i),intent='evergreen',readiness=45,claim_signal=True,external_hrefs=2,query_hrefs=1,reason='duplicate_scope_unknown') for i in ids]
rows[0]['title']='Tiêu đề <img src=x onerror=alert(1)>'
rows[1]['external_hrefs']=rows[1]['query_hrefs']=None
data=dict(status='preview',scope='fixed_pilot_display_only',read_only=True,execution_allowed=False,facts_verified=False,duplicate_scope_complete=False,observed=12,blocked=12,inventory_counts=dict(publish=2207,draft=11,pending=0,future=0,private=0),rows=rows)
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
    print('PASS',label,flush=True)
with sync_playwright() as p:
    browser=p.chromium.launch(channel='chrome',headless=True)
    for width in [320,390,768,1440]:
        page=browser.new_page(viewport={'width':width,'height':900})
        calls=[];mode=['ok']
        def route(r):
            if r.request.url=='https://qa.invalid/wp-admin/admin.php':
                return r.fulfill(content_type='text/html; charset=utf-8',body='<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>body{font:14px sans-serif;margin:12px}button{font:inherit}'+css+'</style>'+html+'<script>'+js+'</script>')
            if r.request.url!='https://qa.invalid/wp-admin/admin-post.php':return r.abort()
            calls.append((r.request.method,r.request.post_data))
            body=json.loads(json.dumps(data))
            if mode[0]=='clearance':body['execution_allowed']=True
            if mode[0]=='duplicate':body['rows'][1]=body['rows'][0]
            if mode[0]=='counts':body['inventory_counts']['publish']=5001
            if mode[0]=='href':body['rows'][0]['query_hrefs']=3
            if mode[0]=='403':return r.fulfill(status=403,content_type='application/json',body='{}')
            return r.fulfill(content_type='application/json',body=json.dumps({'success':True,'data':body}))
        page.route('**/*',route);page.goto('https://qa.invalid/wp-admin/admin.php')
        start=page.locator('[data-p3-start]');status=page.locator('[data-p3-status]')
        ck(len(calls)==0,f'{width} no auto fetch')
        ck(start.bounding_box()['height']>=44,f'{width} tap')
        start.click();page.wait_for_function("document.querySelectorAll('.p3-list li').length===6")
        ck(calls==[('POST','action=aiseos_content_pilot_preview&_wpnonce=qa-nonce')],f'{width} strict POST')
        ck(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width} no overflow')
        ck('Đã quan sát 12/12' in status.inner_text(),f'{width} success')
        ck('Tiêu đề <img src=x onerror=alert(1)>' in page.locator('.p3-list').inner_text() and page.locator('.p3-list img').count()==0,f'{width} escaped')
        ck('Chưa đọc được href' in page.locator('.p3-list').inner_text(),f'{width} unknown not zero')
        page.get_by_role('button',name='Xem thêm').click();ck(page.locator('.p3-list li').count()==12,f'{width} expand')
        page.get_by_role('button',name='Thu gọn').click();ck(page.locator('.p3-list li').count()==6 and len(calls)==1,f'{width} collapse no request')
        for bad in ['clearance','duplicate','counts','href','403']:
            mode[0]=bad;start.click();page.wait_for_function("!document.querySelector('[data-p3-start]').disabled")
            ck('Không thể xác minh' in status.inner_text() and page.locator('.p3-list').count()==0,f'{width} reject {bad}')
        page.locator('#aiseos-content-pilot-preview').evaluate("(e)=>e.dataset.endpoint='https://evil.invalid/wp-admin/admin-post.php'")
        old=len(calls);start.click();ck(len(calls)==old and 'Endpoint không hợp lệ' in status.inner_text(),f'{width} cross origin')
        page.close()
    browser.close()
print(f'P3C BROWSER QA {n}/{n}')
