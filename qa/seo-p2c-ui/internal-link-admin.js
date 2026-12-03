(function () {
    'use strict';
    const root = document.getElementById('aiseos-internal-link-preview');
    if (!root) return;
    const start = root.querySelector('[data-ailp-start]'), stop = root.querySelector('[data-ailp-stop]');
    const status = root.querySelector('[data-ailp-status]'), result = root.querySelector('[data-ailp-result]');
    if (!start || !stop || !status || !result) return;
    const labels = {EXISTING:'Đã quan sát link', EXISTING_ALIAS:'Đã quan sát alias', REVIEW_CONTEXT:'Cần rà soát', BLOCKED_EVIDENCE:'Thiếu bằng chứng', SKIP:'Không phù hợp'};
    const kinds = {post:'Bài', page:'Trang', product:'Sản phẩm', category:'Danh mục'};
    const own = (o,k) => Object.prototype.hasOwnProperty.call(o,k);
    const ident = v => typeof v === 'string' && /^(post|page|product|category):[1-9][0-9]{0,18}$/.test(v);
    const integer = (v,max) => Number.isInteger(v) && v >= 0 && v <= max;
    const record = o => o !== null && typeof o === 'object' && !Array.isArray(o);
    let active = null, generation = 0;
    function validate(v) {
        if (!record(v) || v.status !== 'preview' || v.read_only !== true || v.candidate_count !== 0 ||
            v.absence_verified !== false || v.rendered_graph_verified !== false || v.orphan_status_available !== false ||
            v.scope !== 'fixed_pilot_current_stored_only' || v.live_audit_verified !== false || v.alias_verified !== false ||
            v.source_count !== 12 || v.target_count !== 14 || v.pair_count !== 23 || typeof v.native_dom_available !== 'boolean' ||
            !Array.isArray(v.rows) || v.rows.length !== 23 || !record(v.decisions) || !record(v.sources)) return false;
        const counts = Object.fromEntries(Object.keys(labels).map(k=>[k,0]));
        const seen = new Set(), sourceIds = new Set(), targetIds = new Set();
        for (const r of v.rows) {
            if (!record(r) || !ident(r.source) || !ident(r.target) || !r.source.startsWith('post:') ||
                r.source === r.target || !own(labels,r.decision) || r.decision === 'EXISTING_ALIAS' || r.alias_observed !== false ||
                !record(r.observed_scopes) || !integer(r.observed_scopes.stored,200) ||
                r.observed_scopes.rendered !== 0 || r.observed_scopes.navigation !== 0) return false;
            if (r.decision === 'EXISTING' && r.observed_scopes.stored === 0) return false;
            const k = r.source + '>' + r.target;
            if (seen.has(k)) return false;
            seen.add(k); sourceIds.add(r.source); targetIds.add(r.target); counts[r.decision]++;
        }
        return sourceIds.size === 12 && targetIds.size <= 14 && Object.keys(v.decisions).length === 5 &&
            Object.keys(counts).every(k=>v.decisions[k]===counts[k]) && v.sources.attempted===12 && v.sources.accepted===0 &&
            integer(v.sources.skipped,12) && integer(v.sources.blocked,12) && v.sources.skipped+v.sources.blocked===12;
    }
    function el(tag,text,cls) {
        const n=document.createElement(tag); if(text!==undefined)n.textContent=text; if(cls)n.className=cls; return n;
    }
    function name(id) { const [kind,num]=id.split(':'); return kinds[kind]+' #'+num; }
    function display(v) {
        const frag=document.createDocumentFragment(), grid=el('div',undefined,'ailp-summary');
        for (const [k,l] of Object.entries(labels)) {
            const cell=el('div',undefined,'ailp-stat'); cell.append(el('span',l),el('strong',String(v.decisions[k])));grid.append(cell);
        }
        frag.append(grid,el('p','Đề xuất mới: 0. '+(v.native_dom_available?'Có DOM native.':'Thiếu DOM native; kết quả bị giới hạn.')+' Chỉ quan sát nội dung lưu.'));
        const list=el('ul',undefined,'ailp-rows');
        for (const r of v.rows) {
            const row=el('li');row.append(el('span',name(r.source)+' → '+name(r.target),'ailp-pair'),el('span',labels[r.decision],'ailp-decision'));list.append(row);
        }
        frag.append(list);result.replaceChildren(frag);
    }
    function busy(v){start.disabled=v;stop.disabled=!v;root.setAttribute('aria-busy',String(v));}
    start.addEventListener('click',async function(){
        if(active)return;
        let url;
        try {url=new URL(root.dataset.endpoint,location.href);
            if(url.origin!==location.origin || url.username || url.password || url.search || url.hash || !url.pathname.endsWith('/wp-admin/admin-post.php') ||
                typeof root.dataset.nonce!=='string'||!root.dataset.nonce||root.dataset.nonce.length>128) throw Error();
        } catch(e){status.textContent='Endpoint không hợp lệ. Tải lại trang.';return;}
        const ticket=++generation, controller=new AbortController();active=controller;busy(true);result.replaceChildren();
        status.textContent='Đang đọc dữ liệu pilot…';
        let timedOut=false;
        const timer=setTimeout(()=>{timedOut=true;controller.abort();},30000);
        try {
            const r=await fetch(url.href,{method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',
                body:new URLSearchParams({action:'aiseos_internal_link_preview',_wpnonce:root.dataset.nonce}),signal:controller.signal});
            if(ticket!==generation)return;
            if(!r.ok)throw Error();
            const contentType=r.headers.get('content-type')||'';
            if(!contentType.toLowerCase().includes('application/json'))throw Error();
            const text=await r.text();if(text.length>131072)throw Error();
            const payload=JSON.parse(text);if(ticket!==generation)return;
            if(!payload||payload.success!==true||!validate(payload.data))throw Error();
            display(payload.data);status.textContent='Đã đối chiếu 23 cặp. Chỉ đọc.';
        }catch(e){if(ticket===generation){result.replaceChildren();status.textContent=timedOut?'Hết thời gian chờ. Có thể thử lại.':'Không đủ bằng chứng hoặc phiên hết hạn. Tải lại hoặc thử lại.';}}
        finally{clearTimeout(timer);if(ticket===generation){active=null;busy(false);}}
    });
    stop.addEventListener('click',function(){
        if(!active)return;
        // Aborting browser wait does not promise to terminate an already running PHP read.
        generation++;active.abort();active=null;busy(false);result.replaceChildren();
        status.textContent='Đã dừng chờ. Lượt đọc trên máy chủ có thể vẫn đang kết thúc.';
    });
})();
