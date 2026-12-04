import {chromium} from 'playwright';
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const fixture=JSON.parse(readFileSync(process.argv[2],'utf8'));
const origin='http://127.0.0.1:8765';
const url=origin+'/wp-admin/admin.php?page=aiseos-seo-studio';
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
  ck([302,303,401,403].includes(r.status())&&!(await r.text()).includes('Rà soát 1 bài mẫu'),'unauthorized GET '+user);
  const p=await c.request.post(url,{form:{action:'aiseos_evidence_preview',_wpnonce:'invalid'},maxRedirects:0});
  ck([302,303,401,403].includes(p.status())&&!(await p.text()).includes('data-action="NO_OP"'),'unauthorized POST '+user);
  await c.close();
 }
 for(const width of [320,390,768,1440]){
  const c=await ctx('admin',width),p=await c.newPage(),errs=[];
  p.on('pageerror',e=>errs.push(String(e)));
  const resp=await p.goto(url);
  ck(resp.status()===200,width+' real wp-admin GET');
  const card=p.locator('.aiseos-p4i-admin');
  ck(await card.count()===1&&await p.locator('.aiseos-p3c-admin').count()===1,width+' P3 and P4 independent cards');
  ck(await p.locator('input[name=action][value=aiseos_p2_enable]').count()===1&&await p.locator('input[name=action][value=aiseos_p2_queue]').count()===1,width+' old controls');
  const nonce=await card.locator('[name=_wpnonce]').inputValue();
  const p3nonce=await p.locator('.aiseos-p3c-admin [name=_wpnonce]').inputValue();
  ck(await card.locator('input').count()===2&&nonce.length>0&&nonce!==p3nonce,width+' distinct nonce form');
  const btn=card.getByRole('button');
  const b=await btn.boundingBox();
  ck(b&&b.height>=44,width+' touch target');
  ck(await card.evaluate(e=>e.scrollWidth<=e.clientWidth+1),width+' no card overflow');
  await btn.focus();ck(await btn.evaluate(e=>document.activeElement===e),width+' focus');
  await Promise.all([p.waitForNavigation(),btn.click()]);
  const panel=p.locator('.aiseos-p4f-review');
  ck(await panel.locator('[data-action=NO_OP]').count()===1&&await panel.locator('[data-article="71152"]').count()===1,width+' fixed result');
  ck(await panel.getByRole('status').count()===1&&(await panel.innerText()).includes('Chưa có dữ liệu'),width+' missing GSC clearly shown');
  ck(await panel.locator('button,input,form,a,textarea,select').count()===0&&await p.locator('input[name=action]').count()===0,width+' no write controls');
  ck(await panel.evaluate(e=>e.scrollWidth<=e.clientWidth+1&&[...e.querySelectorAll('.p4f-card,dd,li')].every(x=>x.scrollWidth<=x.clientWidth+1)),width+' no result clipping');
  await Promise.all([p.waitForNavigation(),p.getByRole('link',{name:'Quay lại AI Content Studio'}).click()]);
  ck(await p.locator('.aiseos-p4i-admin').count()===1,width+' return');
  for(const form of [{action:'aiseos_evidence_preview',_wpnonce:p3nonce},{action:'aiseos_evidence_preview',_wpnonce:nonce,id:'1'}]){
   const r=await c.request.post(url,{form});const body=await r.text();
   ck([200,400,403].includes(r.status())&&body.includes('Không thể rà soát bằng chứng')&&!body.includes('data-action="NO_OP"'),width+' rejected form safe state');
  }
  ck(errs.length===0,width+' no page JS errors');
  await c.close();
 }
 console.log('P4I WP ADMIN HTTP/UI QA '+n+'/'+n);
}finally{await browser.close();}
