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
    const explanations = {
        observed_body_href:'Đã quan sát href trong nội dung; chưa xác minh đích live.',
        cross_topic_existing:'Link đã có nhưng chủ đề khác nhau; cần xem lại ngữ cảnh.',
        existing_model_not_verified:'Link sản phẩm đã có; chưa xác minh model nguồn và đích.',
        existing_policy_review:'Link đã có nhưng nguồn hoặc đích cần rà soát chính sách.',
        no_verified_paragraph:'Chưa có đoạn văn được xác minh.',
        candidate_limit:'Vượt giới hạn đề xuất của planner.',
        metadata_or_route:'Thiếu metadata hoặc bằng chứng URL/canonical/redirect.',
        incomplete_body_observation:'Quan sát nội dung lưu hoặc render chưa đầy đủ.',
        self_link:'Nguồn và đích là cùng một bài.',
        topic_or_policy:'Khác chủ đề hoặc không đạt điều kiện chính sách.'
    };
    const reasonCodes = {EXISTING:['observed_body_href'],EXISTING_ALIAS:['observed_body_href'],
        REVIEW_CONTEXT:['cross_topic_existing','existing_model_not_verified','existing_policy_review','no_verified_paragraph','candidate_limit'],
        BLOCKED_EVIDENCE:['metadata_or_route','incomplete_body_observation'],SKIP:['self_link','topic_or_policy']};
    const fallback = {EXISTING:'Đã quan sát link trong nội dung lưu.',EXISTING_ALIAS:'Đã quan sát alias.',
        REVIEW_CONTEXT:'Cần rà soát ngữ cảnh hoặc điều kiện của đích.',BLOCKED_EVIDENCE:'Chưa đủ bằng chứng; không kết luận thiếu link.',
        SKIP:'Không đạt điều kiện chủ đề hoặc chính sách.'};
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
            if (own(r,'reason') && !reasonCodes[r.decision].includes(r.reason)) return false;
            const k = r.source + '>' + r.target;
            if (seen.has(k)) return false;
            seen.add(k); sourceIds.add(r.source); targetIds.add(r.target); counts[r.decision]++;
        }
        if (own(v,'titles')) {
            if (!record(v.titles) || Object.keys(v.titles).length !== 14 ||
                !Object.entries(v.titles).every(([k,t])=>ident(k) && typeof t==='string' && t.trim()!=='' && t.length<=512) ||
                ![...sourceIds,...targetIds].every(k=>own(v.titles,k))) return false;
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
        const list=el('ul',undefined,'ailp-rows'), controls=el('div',undefined,'ailp-pagination');
        const count=el('span',undefined,'ailp-count');count.setAttribute('role','status');
        const more=el('button','Xem thêm','button ailp-more');more.type='button';
        const collapse=el('button','Thu gọn','button ailp-collapse');collapse.type='button';
        const buttons=new Map();let selected='ALL',limit=6;
        function title(id){return v.titles&&own(v.titles,id)?v.titles[id]:name(id);}
        function refresh(){
            const rows=selected==='ALL'?v.rows:v.rows.filter(r=>r.decision===selected);
            const shown=rows.slice(0,limit), items=document.createDocumentFragment();
            for(const r of shown){
                const row=el('li');const pair=el('div',undefined,'ailp-pair');
                pair.append(el('span',title(r.source),'ailp-title'),el('span','→ '+title(r.target),'ailp-title'),
                    el('small',name(r.source)+' → '+name(r.target),'ailp-id'));
                const detail=el('div',undefined,'ailp-detail');
                detail.append(el('strong',labels[r.decision],'ailp-decision'),
                    el('small',own(r,'reason')?explanations[r.reason]:fallback[r.decision],'ailp-reason'));
                row.append(pair,detail);items.append(row);
            }
            list.replaceChildren(items);
            count.textContent=shown.length+'/'+rows.length+' cặp'+(rows.length?'':' — Không có kết quả');
            more.hidden=shown.length>=rows.length;collapse.hidden=limit<=6||rows.length<=6;
            for(const [k,b] of buttons)b.setAttribute('aria-pressed',String(k===selected));
        }
        function filter(k,l,n){
            const b=el('button',undefined,'ailp-stat');b.type='button';b.dataset.filter=k;
            b.append(el('span',l),el('strong',String(n)));buttons.set(k,b);
            b.addEventListener('click',()=>{selected=k;limit=6;refresh();});grid.append(b);
        }
        grid.setAttribute('role','group');grid.setAttribute('aria-label','Lọc theo kết quả');
        filter('ALL','Tất cả',v.pair_count);
        for(const [k,l] of Object.entries(labels))filter(k,l,v.decisions[k]);
        more.addEventListener('click',()=>{limit+=6;refresh();if(more.hidden)collapse.focus();});
        collapse.addEventListener('click',()=>{limit=6;refresh();if(collapse.hidden)more.focus();});
        controls.append(count,more,collapse);
        frag.append(grid,el('p','Đề xuất mới: 0. '+(v.native_dom_available?'Có DOM native.':'Thiếu DOM native; kết quả bị giới hạn.')+' Chỉ quan sát nội dung lưu.'),list,controls);
        refresh();result.replaceChildren(frag);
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
