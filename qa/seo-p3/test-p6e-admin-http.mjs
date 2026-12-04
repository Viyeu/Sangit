import {chromium} from 'playwright';
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const fixture=JSON.parse(readFileSync(process.argv[2],'utf8'));
const origin='http://127.0.0.1:8765',url=origin+'/wp-admin/admin.php?page=aiseos-seo-studio';
const browser=await chromium.launch({headless:true});let n=0;
function ck(v,l){assert.ok(v,l);n++;console.log('PASS '+l);}
try{
 for(const user of [null,'subscriber','admin']){
  for(const width of user==='admin'?[320,390,768,1440]:[390]){
   const c=await browser.newContext({viewport:{width,height:900}});
   await c.route('**/*',r=>r.request().url().startsWith(origin+'/')?r.continue():r.abort());
   if(user)await c.addCookies([{name:fixture.auth_name,value:fixture[user].auth,url:origin},{name:fixture.logged_name,value:fixture[user].logged,url:origin}]);
   const p=await c.newPage();const errors=[];p.on('pageerror',e=>errors.push(String(e)));
   if(user!=='admin'){
     const r=await c.request.get(url,{maxRedirects:0});ck([302,303,401,403].includes(r.status())&&!(await r.text()).includes('GSC — bằng chứng giả lập QA'),'unauthorized '+user);
   }else{
     ck((await p.goto(url)).status()===200,width+' admin GET');
     const card=p.locator('.aiseos-p6e-qa');
     ck(await card.count()===1&&await p.locator('.aiseos-p5h-storage').count()===1,width+' independent cards');
     ck(await card.getByRole('status').innerText()==='Hồ sơ giả lập đã được ghi nhận',width+' observed');
     ck(JSON.stringify(await card.locator('dd').allTextContents())===JSON.stringify(['1','1','0']),width+' exact counts');
     const html=await card.innerHTML();
     ck(!html.includes('QA-PRIVATE-QUERY')&&!html.includes('/tmp/')&&!html.includes('qa-p6c-'),width+' redaction');
     ck(await card.locator('form,input,button,a').count()===0,width+' no actions');
     ck((await card.innerText()).includes('Chưa có dữ liệu GSC thật')&&(await card.innerText()).includes('Không được sửa nội dung'),width+' no clearance');
     ck(await card.evaluate(e=>e.scrollWidth<=e.clientWidth+1),width+' no clipping');
     ck((await p.reload()).status()===200&&await card.getByRole('status').innerText()==='Hồ sơ giả lập đã được ghi nhận',width+' repeat read');
     ck(errors.length===0,width+' no JS error');
   }
   await c.close();
  }
 }
 console.log('P6E WP ADMIN HTTP/UI QA '+n+'/'+n);
}finally{await browser.close();}
