import { chromium } from 'playwright';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
const html=readFileSync(process.argv[2],'utf8');
const browser=await chromium.launch({headless:true});
let total=0;
function ck(ok,name){assert.ok(ok,name);console.log('PASS '+name);total++;}
try{
 for(const width of [390,768,1440]){
  const page=await browser.newPage({viewport:{width,height:900}});
  let network=0,errors=[];
  await page.route('**/*',route=>{network++;return route.abort();});
  page.on('pageerror',err=>errors.push(String(err)));
  await page.setContent(html);
  const p=page.locator('.aiseos-p3c-preview');
  ck(await p.count()===1,width+' panel');
  ck(await p.getByRole('heading',{level:2}).count()===1,width+' heading');
  ck(await p.getByRole('status').count()===1,width+' status');
  ck(await p.getByRole('listitem').count()===12,width+' rows');
  ck(await p.locator('button,input,textarea,select,form,a,[tabindex]').count()===0,width+' no interactive or write controls');
  const bounds=await page.evaluate(()=>({width:document.documentElement.clientWidth,scroll:document.documentElement.scrollWidth,clipped:[...document.querySelectorAll('.aiseos-p3c-preview li')].filter(e=>e.scrollWidth>e.clientWidth+1||e.scrollHeight>e.clientHeight+1).length}));
  ck(bounds.scroll<=bounds.width,width+' no horizontal overflow');
  ck(bounds.clipped===0,width+' no clipped rows');
  await page.keyboard.press('Tab');
  ck(await page.evaluate(()=>!document.activeElement.closest('.aiseos-p3c-preview')),width+' no hidden focus target');
  ck(network===0&&errors.length===0,width+' no network or JS error');
  await page.close();
 }
 console.log('P3C VIEWPORT QA '+total+'/'+total);
}finally{await browser.close();}
