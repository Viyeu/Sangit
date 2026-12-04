(() => {
    'use strict';
    const root=document.getElementById('aiseos-content-pilot-preview');if(!root)return;
    const start=root.querySelector('[data-p3-start]'),stop=root.querySelector('[data-p3-stop]'),status=root.querySelector('[data-p3-status]'),result=root.querySelector('[data-p3-result]');
    if(!start||!stop||!status||!result)return;
    const ids=[70380,70383,70426,70869,71080,71152,71211,71249,71294,71561,71604,71801],keys=['publish','draft','pending','future','private'];
    const reasons={scope_or_policy:'Ngoài phạm vi hoặc cần rà soát chính sách.',duplicate_scope_unknown:'Chưa xác minh đầy đủ trùng mục đích tìm kiếm.'};
    const intents={evergreen:'Thông tin',howto:'Hướng dẫn',news:'Tin tức',comparison:'So sánh',review:'Đánh giá'};
    const own=(o,k)=>Object.prototype.hasOwnProperty.call(o,k),obj=o=>o!==null&&typeof o==='object'&&!Array.isArray(o),num=(n,max)=>Number.isInteger(n)&&n>=0&&n<=max;
    const el=(tag,t,cls)=>{const e=document.createElement(tag);if(t!==undefined)e.textContent=t;if(cls)e.className=cls;return e;};
    function valid(v){
        if(!obj(v)||v.status!=='preview'||v.scope!=='fixed_pilot_display_only'||v.read_only!==true||v.execution_allowed!==false||v.facts_verified!==false||v.duplicate_scope_complete!==false||v.observed!==12||v.blocked!==12||!obj(v.inventory_counts)||Object.keys(v.inventory_counts).length!==5||!keys.every(k=>num(v.inventory_counts[k],5000))||keys.reduce((a,k)=>a+v.inventory_counts[k],0)>5000||v.inventory_counts.publish<12||!Array.isArray(v.rows)||v.rows.length!==12)return false;
        return v.rows.every((r,i)=>obj(r)&&r.id===ids[i]&&typeof r.title==='string'&&r.title.trim()!==''&&r.title.length<=512&&own(intents,r.intent)&&num(r.readiness,100)&&typeof r.claim_signal==='boolean'&&own(reasons,r.reason)&&((r.external_hrefs===null&&r.query_hrefs===null)||(num(r.external_hrefs,200)&&num(r.query_hrefs,r.external_hrefs))));
    }
    function display(v){
        const frag=document.createDocumentFragment(),grid=el('div',undefined,'p3-summary');
        for(const [l,n] of [['Bài publish',v.inventory_counts.publish],['Chưa xuất bản / riêng tư',keys.slice(1).reduce((a,k)=>a+v.inventory_counts[k],0)],['Đã quan sát',12],['Chưa đủ bằng chứng',12]]){const b=el('div',undefined,'p3-stat');b.append(el('small',l),el('strong',String(n)));grid.append(b);}
        const list=el('ul',undefined,'p3-list'),count=el('span',undefined,'p3-count'),more=el('button','Xem thêm','button'),less=el('button','Thu gọn','button');more.type=less.type='button';count.setAttribute('role','status');let limit=6;
        function refresh(){
            const rows=document.createDocumentFragment();
            for(const r of v.rows.slice(0,limit)){const li=el('li');li.append(el('strong',r.title),el('small','#'+r.id+' · '+intents[r.intent]+' · Điểm cấu trúc '+r.readiness+'/100'),el('small',r.external_hrefs===null?'Chưa đọc được href nguồn ngoài.':'Href nguồn ngoài: '+r.external_hrefs+' · Có tham số: '+r.query_hrefs),el('small',reasons[r.reason]+(r.claim_signal?' Có tín hiệu cần nguồn sơ cấp.':''),'p3-reason'));rows.append(li);}
            list.replaceChildren(rows);count.textContent=Math.min(limit,12)+'/12 bài';more.hidden=limit>=12;less.hidden=limit<=6;
        }
        more.addEventListener('click',()=>{limit=12;refresh();less.focus();});less.addEventListener('click',()=>{limit=6;refresh();more.focus();});
        const controls=el('div',undefined,'p3-controls');controls.append(count,more,less);frag.append(grid,el('p','Không có đề xuất được phép thực thi. Snapshot ID không xác minh trùng intent.'),list,controls);refresh();result.replaceChildren(frag);
    }
    let active=null,generation=0;
    function busy(v){start.disabled=v;stop.disabled=!v;}
    stop.addEventListener('click',()=>{if(active){generation++;active.abort();active=null;busy(false);status.textContent='Đã dừng chờ. Không xác nhận hủy xử lý phía server.';}});
    start.addEventListener('click',async()=>{
        if(active)return;result.replaceChildren();
        let url;try{url=new URL(root.dataset.endpoint,location.href);if(url.origin!==location.origin||url.username||url.password||url.search||url.hash||!url.pathname.endsWith('/wp-admin/admin-post.php'))throw Error('endpoint');}catch(e){status.textContent='Endpoint không hợp lệ.';return;}
        const nonce=root.dataset.nonce;if(!nonce||nonce.length>128){status.textContent='Phiên không hợp lệ. Tải lại trang.';return;}
        const g=++generation,c=new AbortController();active=c;busy(true);status.textContent='Đang quan sát nội dung…';
        const timeout=setTimeout(()=>c.abort(),30000);
        try{
            const response=await fetch(url.href,{method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',body:new URLSearchParams({action:'aiseos_content_pilot_preview',_wpnonce:nonce}),signal:c.signal});
            if(!response.ok)throw Error('http');
            const raw=await response.text();if(raw.length>65536)throw Error('size');const p=JSON.parse(raw);
            if(g!==generation)return;if(!obj(p)||p.success!==true||!valid(p.data))throw Error('contract');
            display(p.data);status.textContent='Đã quan sát 12/12 bài. Chỉ đọc.';
        }catch(e){if(g===generation){result.replaceChildren();status.textContent=c.signal.aborted?'Hết thời gian chờ.':'Không thể xác minh kết quả. Tải lại trang hoặc thử lại.';}}
        finally{clearTimeout(timeout);if(g===generation){active=null;busy(false);}}
    });
})();
