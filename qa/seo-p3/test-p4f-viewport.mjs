import { chromium } from 'playwright';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
const html=readFileSync(process.argv[2],'utf8');
const browser=await chromium.launch({headless:true});
let n=0;
function ck(v,l){assert.ok(v,l);n++;console.log('PASS '+l);}
try{
 for(const width of [320,390,768,1440]){
  const page=await browser.newPage({viewport:{width,height:900}});
  let net=0,errors=[];
  await page.route('**/*',route=>{net++;return route.abort();});
  page.on('pageerror',e=>errors.push(String(e)));
  await page.setContent(html);
  const p=page.locator('.aiseos-p4f-review');
  ck(await p.count()===1,width+' one panel');
  ck(await p.locator('.p4f-card').count()===12,width+' 12 cards');
  ck(await p.getByRole('status').count()===1,width+' status');
  ck(await p.locator('[data-action=NO_OP]').count()===12,width+' all no-op');
  ck(await p.locator('form,button,input,a,select,textarea,[tabindex]').count()===0,width+' no controls');
  const g=await page.evaluate(()=>({cols:getComputedStyle(document.querySelector('.p4f-grid')).gridTemplateColumns.split(' ').length,w:document.documentElement.clientWidth,s:document.documentElement.scrollWidth,overflow:[...document.querySelectorAll('.p4f-card,.p4f-note,.p4f-card dd,.p4f-card li')].filter(e=>e.scrollWidth>e.clientWidth+1).length}));
  ck(g.cols===(width===1440?2:1),width+' responsive grid');
  ck(g.s<=g.w&&g.overflow===0,width+' no horizontal clipping');
  ck(net===0&&errors.length===0,width+' no network or JS error');
  await page.close();
 }
 console.log('P4F VIEWPORT QA '+n+'/'+n);
}finally{await browser.close();}
