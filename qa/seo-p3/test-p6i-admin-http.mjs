import {chromium} from 'playwright';
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const fixture=JSON.parse(readFileSync(process.argv[2],'utf8'));
const origin='http://127.0.0.1:8765',url=origin+'/wp-admin/admin.php?page=aiseos-seo-studio';
const browser=await chromium.launch({headless:true});
let n=0;
function ck(v,l){assert.ok(v,l);n++;console.log('PASS '+l);}
async function ctx(user,width=390){
 const c=await browser.newContext({viewport:{width,height:900}});
 await c.route('**/*',r=>r.request().url().startsWith(origin+'/')?r.continue():r.abort());
 if(user)await c.addCookies([{name:fixture.auth_name,value:fixture[user].auth,url:origin},{name:fixture.logged_name,value:fixture[user].logged,url:origin}]);
 return c;
}
try{
 for(const user of [null,'subscriber']){
  const c=await ctx(user);
  const r=await c.request.get(url,{maxRedirects:0});
  ck([302,303,401,403].includes(r.status())&&!(await r.text()).includes('Kiểm tra HTTP observer'),'unauthorized GET '+user);
  const p=await c.request.post(url,{form:{action:'aiseos_http_observer_preview',_wpnonce:'invalid'},maxRedirects:0});
  ck([302,303,401,403].includes(p.status())&&!(await p.text()).includes('Đã đọc metadata HTTP observer'),'unauthorized POST '+user);
  await c.close();
 }
 for(const width of [320,390,768,1440]){
  const c=await ctx('admin',width),p=await c.newPage(),errors=[];
  p.on('pageerror',e=>errors.push(String(e)));
  ck((await p.goto(url)).status()===200,width+' Studio GET');
  const card=p.locator('.aiseos-p6i-observer');
  ck(await card.count()===1&&await p.locator('.aiseos-p5h-storage').count()===1&&await p.locator('.aiseos-p4i-admin').count()===1,width+' independent cards');
  const nonce=await card.locator('[name=_wpnonce]').inputValue(),other=await p.locator('.aiseos-p5h-storage [name=_wpnonce]').inputValue();
  ck(await card.locator('input').count()===2&&nonce.length>0&&nonce!==other,width+' nonce');
  const btn=card.getByRole('button',{name:'Kiểm tra HTTP observer'});
  const rect=await btn.boundingBox();
  ck(rect&&rect.height>=44&&await card.evaluate(e=>e.scrollWidth<=e.clientWidth+1),width+' touch and layout');
  await btn.focus();ck(await btn.evaluate(e=>document.activeElement===e),width+' focus');
  const [r]=await Promise.all([p.waitForNavigation(),btn.click()]);
  ck(r.status()===200,width+' report HTTP');
  ck(await p.getByRole('status').filter({hasText:'Đã đọc metadata HTTP observer.'}).count()===1,width+' expected report');
  ck((await p.locator('.aiseos-p2-studio').innerText()).includes('GSC vẫn BLOCKED'),width+' no release');
  ck(await p.locator('.aiseos-p2-studio h2').count()===13,width+' fixed hook list');
  ck(!(await p.content()).includes('QA-CAPTURED-SECRET-DO-NOT-RETURN'),width+' no closure state');
  ck(await p.locator('.aiseos-p2-studio form,.aiseos-p2-studio input,.aiseos-p2-studio button').count()===0,width+' no execute controls');
  ck(await p.locator('.aiseos-p2-studio').evaluate(e=>e.scrollWidth<=e.clientWidth+1),width+' result layout');
  await Promise.all([p.waitForNavigation(),p.getByRole('link',{name:'Quay lại AI Content Studio'}).click()]);
  ck(await p.locator('.aiseos-p6i-observer').count()===1,width+' return');
  for(const form of [{action:'aiseos_http_observer_preview',_wpnonce:other},{action:'aiseos_http_observer_preview',_wpnonce:nonce,hook:'qa'}]){
   const rr=await c.request.post(url,{form});const t=await rr.text();
   ck([200,400,403].includes(rr.status())&&t.includes('Không thể kiểm tra HTTP observer.')&&!t.includes('Đã đọc metadata HTTP observer.'),width+' rejected POST');
  }
  ck(errors.length===0,width+' JS clean');
  await c.close();
 }
 console.log('P6I HTTP OBSERVER BROWSER QA '+n+'/'+n);
}finally{await browser.close();}
