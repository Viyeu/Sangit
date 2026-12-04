import {chromium} from 'playwright';
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const fixture=JSON.parse(readFileSync(process.argv[2],'utf8'));
const origin='http://127.0.0.1:8765';
const url=origin+'/wp-admin/admin.php?page=aiseos-seo-studio';
const browser=await chromium.launch({headless:true});
let n=0;
function ck(v,msg){assert.ok(v,msg);n++;console.log('PASS '+msg);}
async function ctx(user,width=390){
 const c=await browser.newContext({viewport:{width,height:900}});
 await c.route('**/*',r=>r.request().url().startsWith(origin+'/')?r.continue():r.abort());
 if(user)await c.addCookies([{name:fixture.auth_name,value:fixture[user].auth,url:origin},{name:fixture.logged_name,value:fixture[user].logged,url:origin}]);
 return c;
}
try{
 const anon=await ctx();
 const ar=await anon.request.get(url,{maxRedirects:0});
 ck([302,303,401,403].includes(ar.status()),'anonymous HTTP denied');
 await anon.close();
 const sub=await ctx('subscriber');
 const sr=await sub.request.get(url,{maxRedirects:0});
 ck([302,303,403].includes(sr.status())&&!((await sr.text()).includes('Xem trước 12 bài mẫu')),'subscriber HTTP denied');
 await sub.close();
 for(const width of [320,390,768,1440]){
  const c=await ctx('admin',width),p=await c.newPage();
  const errs=[];p.on('pageerror',e=>errs.push(String(e)));
  const resp=await p.goto(url);
  ck(resp.status()===200,width+' actual wp-admin GET');
  const card=p.locator('.aiseos-p3c-admin');
  ck(await card.count()===1&&await card.getByRole('button').count()===1,width+' preview card');
  ck(await p.locator('form input[name=action][value=aiseos_p2_enable]').count()===1&&await p.locator('form input[name=action][value=aiseos_p2_queue]').count()===1,width+' existing P2 forms');
  const grids=p.locator('.p2-price-grid');
  ck(await grids.count()===2,width+' pricing grids');
  for(const grid of await grids.all()){
   const rect=await grid.evaluate(e=>({cols:getComputedStyle(e).gridTemplateColumns.split(' ').length,overflow:e.scrollWidth>e.clientWidth+1,viewport:innerWidth,gridWidth:e.clientWidth,gridScroll:e.scrollWidth,tracks:getComputedStyle(e).gridTemplateColumns,children:[...e.querySelectorAll('div,label,input,select')].map(x=>({tag:x.tagName,id:x.id,width:x.getBoundingClientRect().width,client:x.clientWidth,scroll:x.scrollWidth,minWidth:getComputedStyle(x).minWidth,marginInline:getComputedStyle(x).marginInline,boxSizing:getComputedStyle(x).boxSizing}))}));
   console.log('P3D grid geometry '+width+' '+JSON.stringify(rect));
   ck(rect.cols===(width<783?1:2)&&!rect.overflow,width+' responsive pricing grid');
  }
  const nonce=await card.locator('input[name=_wpnonce]').inputValue();
  ck(await card.locator('input').count()===2&&nonce.length>0,width+' strict form fields');
  const btn=card.getByRole('button');
  const b=await btn.boundingBox();
  ck(b&&b.height>=44,width+' 44px target');
  ck(await card.evaluate(el=>el.scrollWidth<=el.clientWidth+1),width+' card no horizontal overflow');
  await btn.focus();ck(await btn.evaluate(e=>document.activeElement===e),width+' keyboard focus');
  await Promise.all([p.waitForNavigation(),btn.click()]);
  const panel=p.locator('.aiseos-p3c-preview');
  ck(await panel.getByRole('listitem').count()===12,width+' POST real preview');
  ck(await panel.getByRole('heading',{name:'Kết quả 12 bài mẫu'}).count()===1,width+' distinct result heading');
  ck(await panel.locator('.p3d-metric').count()===2,width+' summary metrics');
  ck(await panel.locator('[data-action=NO_OP]').count()===12&&await panel.locator('.p3d-state').filter({hasText:/^Chưa thực hiện$/}).count()===12,width+' localized NO_OP');
  ck(!(await panel.innerText()).includes('NO_OP'),width+' no technical action text');
  ck(await panel.locator('form,button,input,textarea,select').count()===0&&await p.locator('input[name=action][value=aiseos_p2_enable]').count()===0,width+' no write controls in result');
  ck(await panel.evaluate(e=>e.scrollWidth<=e.clientWidth+1),width+' result no horizontal overflow');
  await Promise.all([p.waitForNavigation(),p.getByRole('link',{name:'Quay lại AI Content Studio'}).click()]);
  ck(await p.locator('.aiseos-p3c-admin').count()===1,width+' return to Studio');
  const wrong=await c.request.post(url,{form:{action:'aiseos_content_preview',_wpnonce:'invalid'}});
  const wrongBody=await wrong.text();
  ck([200,403].includes(wrong.status())&&wrongBody.includes('Không thể xem trước')&&!wrongBody.includes('data-action="NO_OP"'),width+' invalid nonce safe page');
  const extra=await c.request.post(url,{form:{action:'aiseos_content_preview',_wpnonce:nonce,id:'123'}});
  ck([200,400].includes(extra.status())&&(await extra.text()).includes('Không thể xem trước'),width+' extra field safe page');
  ck(errs.length===0,width+' no page JS errors');
  await c.close();
 }
 console.log('P3C WP ADMIN HTTP/UI QA '+n+'/'+n);
}finally{await browser.close();}
