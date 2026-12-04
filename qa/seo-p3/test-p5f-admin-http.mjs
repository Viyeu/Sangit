import {chromium} from 'playwright';
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const fixture=JSON.parse(readFileSync(process.argv[2],'utf8'));
const mode=process.argv[3];
assert.ok(['missing','drift','matched-synthetic'].includes(mode),'explicit fixture mode required');
const origin='http://127.0.0.1:8765';
const url=origin+'/wp-admin/admin.php?page=aiseos-seo-studio';
const browser=await chromium.launch({headless:true});
let n=0;
function ck(v,l){assert.ok(v,l);n++;console.log('PASS '+l);}
async function context(user,width=390){
 const c=await browser.newContext({viewport:{width,height:900}});
 await c.route('**/*',r=>r.request().url().startsWith(origin+'/')?r.continue():r.abort());
 if(user)await c.addCookies([{name:fixture.auth_name,value:fixture[user].auth,url:origin},{name:fixture.logged_name,value:fixture[user].logged,url:origin}]);
 return c;
}
try{
 for(const user of [null,'subscriber']){
  const c=await context(user);
  const r=await c.request.post(url,{form:{action:'aiseos_evidence_preview',_wpnonce:'invalid'},maxRedirects:0});
  ck([302,303,401,403].includes(r.status())&&!(await r.text()).includes('data-action="NO_OP"'),mode+' unauthorized '+user);
  await c.close();
 }
 for(const width of [320,390,768,1440]){
  const c=await context('admin',width),p=await c.newPage(),errs=[];
  p.on('pageerror',e=>errs.push(String(e)));
  ck((await p.goto(url)).status()===200,mode+' '+width+' actual Studio');
  const card=p.locator('.aiseos-p4i-admin');
  ck(await card.count()===1&&await p.locator('.aiseos-p3c-admin').count()===1,mode+' '+width+' P3/P4 cards');
  const nonce=await card.locator('[name=_wpnonce]').inputValue();
  const btn=card.getByRole('button');
  ck(await card.locator('input').count()===2&&nonce.length>0,mode+' '+width+' strict form');
  const rect=await btn.boundingBox();
  ck(rect&&rect.height>=44&&await card.evaluate(e=>e.scrollWidth<=e.clientWidth+1),mode+' '+width+' touch and layout');
  await btn.focus();ck(await btn.evaluate(e=>document.activeElement===e),mode+' '+width+' focus');
  const [response]=await Promise.all([p.waitForNavigation(),btn.click()]);
  const html=await p.content();
  if(mode==='missing'||mode==='matched-synthetic'){
   ck(response.status()===200,mode+' '+width+' HTTP result');
   const panel=p.locator('.aiseos-p4f-review');
   ck(await panel.locator('[data-action=NO_OP][data-article="71152"]').count()===1,mode+' '+width+' one pilot');
   const claim=panel.locator('dt').filter({hasText:'Claim đã ghi nhận'}).locator('xpath=following-sibling::dd[1]');
   ck((await claim.innerText()).trim()===(mode==='matched-synthetic'?'1':'Chưa có'),mode+' '+width+' exact claim count');
   if(mode==='matched-synthetic'){
    ck((await panel.innerText()).includes('Mới rà soát claim chọn lọc'),mode+' '+width+' selected claims only');
    ck((await panel.innerText()).includes('Chưa xác minh đầy đủ thông tin')&&(await panel.innerText()).includes('Chưa xác minh nhu cầu'),mode+' '+width+' no clearance');
   }
   ck((await panel.innerText()).includes('Chưa có dữ liệu · Dòng dương: Chưa có'),mode+' '+width+' missing GSC shown');
   ck(await panel.locator('form,input,button,textarea,select').count()===0&&await panel.evaluate(e=>e.scrollWidth<=e.clientWidth+1),mode+' '+width+' read-only unclipped');
  }else{
   ck([200,409].includes(response.status()),mode+' '+width+' safe response status');
   ck(await p.getByRole('status').filter({hasText:'Không thể rà soát bằng chứng'}).count()===1,mode+' '+width+' mismatch message');
   ck(await p.locator('[data-action=NO_OP],.aiseos-p4f-review').count()===0,mode+' '+width+' no invalid report');
  }
  ck(!html.includes('8740000')&&!html.includes('sangit-p3-claim-observations/1')&&!html.includes('AISEOS_P5_QA_PRIVATE_ROOT')&&!html.includes('QA-REDACT-ME')&&!html.includes('QA-PRIVATE-FIXTURE-MARKER')&&!html.includes('SYNTHETIC QA ONLY: fixture text'),mode+' '+width+' no private archive or path');
  ck(await p.locator('input[name=action][value=aiseos_p2_enable]').count()===0,mode+' '+width+' no execution controls');
  await Promise.all([p.waitForNavigation(),p.getByRole('link',{name:'Quay lại AI Content Studio'}).click()]);
  ck(await p.locator('.aiseos-p4i-admin').count()===1,mode+' '+width+' return');
  const bad=await c.request.post(url,{form:{action:'aiseos_evidence_preview',_wpnonce:nonce,path:'qa'}});
  ck([200,400].includes(bad.status())&&(await bad.text()).includes('Không thể rà soát bằng chứng'),mode+' '+width+' client path denied');
  ck(errs.length===0,mode+' '+width+' no page JS error');
  await c.close();
 }
 console.log('P5E WP ADMIN HTTP/UI QA '+mode+' '+n+'/'+n);
}finally{await browser.close();}
