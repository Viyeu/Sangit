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
   if(user!=='admin'){
     const r=await c.request.get(url,{maxRedirects:0});ck([302,303,401,403].includes(r.status())&&!(await r.text()).includes('Theo dõi hiệu quả SEO — QA'),'unauthorized '+user);
   }else{
     const p=await c.newPage(),errors=[];p.on('pageerror',e=>errors.push(String(e)));
     ck((await p.goto(url)).status()===200,width+' GET');
     const card=p.locator('.aiseos-p10b');
     ck(await card.count()===1&&await p.locator('.aiseos-p8c').count()===1,width+' independent P8/P10');
     ck(await card.locator('.aiseos-p10-window').count()===3,width+' three windows');
     const t=await card.innerText();
     ck(t.includes('14 → 21')&&t.includes('28 → 42')&&t.includes('10.00% → 12.50%'),width+' exact counts');
     ck(t.includes('28 ngày')&&t.includes('Chưa đủ dữ liệu sau thay đổi'),width+' missing not zero');
     ck(t.includes('không tự rollback')&&t.includes('không phải GSC thật')&&!t.includes('QA-PRIVATE-QUERY'),width+' no clearance or raw query');
     ck(await card.locator('form,input,button,a,script').count()===0,width+' no actions');
     ck(await card.evaluate(e=>e.scrollWidth<=e.clientWidth+1),width+' no clipping');
     ck((await p.reload()).status()===200&&(await card.innerText())===t,width+' repeat observation');
     ck(errors.length===0,width+' no JS error');
   }
   await c.close();
  }
 }
 console.log('P10C WP ADMIN HTTP/UI QA '+n+'/'+n);
}finally{await browser.close();}
