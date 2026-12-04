import {chromium} from 'playwright';
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const fixture=JSON.parse(readFileSync(process.argv[2],'utf8'));
const mode=process.argv[3];
assert.ok(['blocked','observed'].includes(mode));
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
  ck([302,303,401,403].includes(r.status())&&!(await r.text()).includes('Kiểm tra kho riêng'),mode+' unauthorized GET '+user);
  const p=await c.request.post(url,{form:{action:'aiseos_storage_canary_preview',_wpnonce:'invalid'},maxRedirects:0});
  ck([302,303,401,403].includes(p.status())&&!(await p.text()).includes('PHP đọc file mẫu: PASS'),mode+' unauthorized POST '+user);
  await c.close();
 }
 for(const width of [320,390,768,1440]){
  const c=await ctx('admin',width),p=await c.newPage(),errors=[];
  p.on('pageerror',e=>errors.push(String(e)));
  ck((await p.goto(url)).status()===200,mode+' '+width+' Studio GET');
  const card=p.locator('.aiseos-p5h-storage');
  ck(await card.count()===1&&await p.locator('.aiseos-p4i-admin').count()===1&&await p.locator('.aiseos-p3c-admin').count()===1,mode+' '+width+' independent cards');
  const nonce=await card.locator('[name=_wpnonce]').inputValue();
  const other=await p.locator('.aiseos-p4i-admin [name=_wpnonce]').inputValue();
  ck(await card.locator('input').count()===2&&nonce.length>0&&nonce!==other,mode+' '+width+' independent nonce');
  const btn=card.getByRole('button',{name:'Kiểm tra kho riêng'});
  const rect=await btn.boundingBox();
  ck(rect&&rect.height>=44&&await card.evaluate(e=>e.scrollWidth<=e.clientWidth+1),mode+' '+width+' touch and layout');
  await btn.focus();ck(await btn.evaluate(e=>document.activeElement===e),mode+' '+width+' focus');
  const [r]=await Promise.all([p.waitForNavigation(),btn.click()]);
  ck(mode==='observed'?r.status()===200:[200,409].includes(r.status()),mode+' '+width+' HTTP status');
  ck(await p.getByRole('status').filter({hasText:'PHP đọc file mẫu: '+(mode==='observed'?'PASS':'BLOCKED')}).count()===1,mode+' '+width+' expected result');
  ck((await p.locator('.aiseos-p2-studio').innerText()).includes('Chưa được nhập dữ liệu thật.'),mode+' '+width+' no import clearance');
  const html=await p.content();
  ck(!html.includes('/home/smbhcom')&&!html.includes('SANGIT SEO PRIVATE STORAGE CANARY')&&!html.includes('9600f1e9124015320'),mode+' '+width+' no raw content/path/hash');
  ck(await p.locator('.aiseos-p2-studio form,.aiseos-p2-studio input,.aiseos-p2-studio button').count()===0,mode+' '+width+' no action control');
  ck(await p.locator('.aiseos-p2-studio').evaluate(e=>e.scrollWidth<=e.clientWidth+1),mode+' '+width+' result no clipping');
  await Promise.all([p.waitForNavigation(),p.getByRole('link',{name:'Quay lại AI Content Studio'}).click()]);
  ck(await p.locator('.aiseos-p5h-storage').count()===1,mode+' '+width+' return');
  for(const form of [{action:'aiseos_storage_canary_preview',_wpnonce:other},{action:'aiseos_storage_canary_preview',_wpnonce:nonce,path:'qa'}]){
   const rr=await c.request.post(url,{form});const t=await rr.text();
   ck([200,400,403].includes(rr.status())&&t.includes('Chưa xác minh được kho lưu trữ riêng')&&!t.includes('PHP đọc file mẫu: PASS'),mode+' '+width+' rejected request');
  }
  ck(errors.length===0,mode+' '+width+' no JS error');
  await c.close();
 }
 console.log('P5H WP ADMIN HTTP/UI QA '+mode+' '+n+'/'+n);
}finally{await browser.close();}
