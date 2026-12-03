"""Bounded public browser observations. No auth, no actions, no negative-link inference."""
import json, re, sys, time
from urllib.parse import urlsplit, parse_qsl
from playwright.sync_api import sync_playwright

HOST = "https://sangit.vn"
PAGES = {
 71561:"/may-lanh-khong-nhan-remote-kiem-tra.html",
 71211:"/dieu-hoa-bat-lai-khong-chay-ngay.html",
 71249:"/che-do-dry-dieu-hoa-khi-nao-dung.html",
 71294:"/dieu-hoa-co-mui-hoi-kiem-tra.html",
 71080:"/dieu-hoa-nho-nuoc-trong-phong.html",
 70869:"/dieu-hoa-chay-nhung-phong-lau-mat.html",
 70383:"/ma-loi-dieu-hoa-cac-hang.html",
 70380:"/huong-dan-su-dung-dieu-hoa-panasonic.html",
 70426:"/so-sanh-dieu-hoa-daikin-panasonic-lg.html",
 71152:"/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html",
 71801:"/may-say-tu-tang-thoi-gian.html",
 71604:"/tds-thap-co-chac-nuoc-sach.html"
}
EXTRA = {
 "/dich-vu-dien-lanh.html","/dich-vu-dien-lanh",
 "/cua-hang/may-lanh-daikin-inverter-1-hp-ftkb25zvmv.html",
 "/dieu-hoa-sharp-airest-duoc-vinh-danh-trong-bo-san-pham-nang-tam-song-khoe-tieu-bieu-tai-better-choice-award-2026.html",
 "/cach-sap-xep-tu-lanh-an-toan-tiet-kiem-dien.html",
 "/so-sanh-may-loc-nuoc-karofi-kangaroo-ao-smith.html",
 "/quan-ao-khong-duoc-cho-vao-may-say.html",
 "/ve-sinh-bo-loc-xo-vai-may-say.html",
 "/theo-doi-lich-thay-loi-loc-nuoc.html"
}
KNOWN = sorted(set(PAGES.values()) | EXTRA)
EXCLUDE = 'nav, header, footer, aside, #comments, .comments-area, .comment-list, .comment-respond, .related-posts, .related, .post-navigation, script, style, template, noscript, [hidden], [aria-hidden="true"]'

def observation(browser, ident, path):
    url=HOST+path
    ctx=browser.new_context(viewport={"width":1280,"height":800},
        service_workers="block", accept_downloads=False, java_script_enabled=True)
    blocked=0
    allowed=0
    def guard(route):
        nonlocal blocked,allowed
        req=route.request
        u=urlsplit(req.url)
        # Only the exact navigation plus tightly bounded same-site static JS/CSS GETs.
        static=(
          req.resource_type in ("script","stylesheet")
          and re.fullmatch(r"/(?:wp-content/(?:themes|plugins)|wp-includes)/[A-Za-z0-9_./-]+\.(?:js|css)",u.path)
          and ".." not in u.path.split("/") and "//" not in u.path
          and all(k=="ver" and re.fullmatch(r"[A-Za-z0-9_.-]{1,80}",v) for k,v in parse_qsl(u.query,keep_blank_values=True))
          and len(u.query)<=100
        )
        ok=(req.method=="GET" and u.scheme=="https" and u.netloc=="sangit.vn"
            and (req.url==url and req.is_navigation_request() and req.frame==page.main_frame or static)
            and allowed<150)
        if ok:
            allowed+=1
            # Do not let browser redirects evade the exact URL/GET policy.
            try:
                response=route.fetch(max_redirects=0,timeout=12000)
                if 300<=response.status<400:
                    route.abort()
                else:
                    route.fulfill(response=response)
            except Exception:
                route.abort()
        else:
            blocked+=1
            route.abort()
    page=ctx.new_page()
    try:
        ctx.route("**/*",guard)
        resp=page.goto(url,wait_until="domcontentloaded",timeout=22000)
        if not resp or resp.status!=200 or page.url!=url:
            return {"id":ident,"status":"BLOCKED_HTTP","http":resp.status if resp else None}
        # Bounded settle, not a claim of network-idle or full page completeness.
        page.wait_for_timeout(600)
        result=page.evaluate("""({ident, known, exclude}) => {
          const main=document.querySelectorAll('main#content');
          const article=document.querySelectorAll('main#content article#post-'+ident);
          // Live theme article.css: explicit Builder post-content node, separate from related/sidebar.
          const builder=document.querySelectorAll('body.single-post.postid-'+ident+' .sqd-node-el-9d3c3ab-content');
          const editorial=builder.length===1||article.length===1;
          const root=builder.length===1?builder[0]:article.length===1?article[0]:main.length===1?main[0]:null;
          const canon=[...document.querySelectorAll('link[rel="canonical"]')].map(x=>x.href);
          if(!root || root.querySelectorAll('a[href]').length>2000) return {scope:'unverified',canonical:canon.length===1?canon[0]:null,observed:[],scope_counts:{builder:builder.length,article:article.length,main:main.length,post_class:document.body.classList.contains('postid-'+ident)}};
          const seen=new Map();
          let inspected=0, eligible=0;
          for(const a of root.querySelectorAll('a[href]')){
            inspected++;
            if(a.closest(exclude) || !a.getClientRects().length) continue;
            const style=getComputedStyle(a);
            if(style.display==='none'||style.visibility==='hidden')continue;
            let u; try{u=new URL(a.href)}catch{continue}
            if(u.origin!=='https://sangit.vn'||u.username||u.password||u.search||!known.includes(u.pathname))continue;
            eligible++;
            const scope=editorial&&a.closest('p')?'article_paragraph':editorial?'editorial_observed':'main_observed';
            const k=u.pathname+'|'+scope;
            if(!seen.has(k))seen.set(k,{path:u.pathname,scope});
          }
          return {scope:builder.length===1?'builder_content':article.length===1?'article_id':'main_only',canonical:canon.length===1?canon[0]:null,
                  inspected,eligible,observed:[...seen.values()].sort((a,b)=>a.path.localeCompare(b.path)||a.scope.localeCompare(b.scope))};
        }""",{"ident":ident,"known":KNOWN,"exclude":EXCLUDE})
        canonical_ok=result.pop("canonical",None)==url
        status="OBSERVED" if result["scope"]!="unverified" and canonical_ok else "BLOCKED_SCOPE"
        return {"id":ident,"status":status,"http":resp.status,"canonical_match":canonical_ok,
                "complete":False,"bound_content_sha":False,"allowed_requests":allowed,"blocked_requests":blocked,**result}
    except Exception as e:
        # Never print raw URLs, headers, cookies or exception text.
        return {"id":ident,"status":"BLOCKED_BROWSER","error_type":type(e).__name__}
    finally:
        ctx.close()

def run():
    with sync_playwright() as p:
        browser=p.chromium.launch(channel="chrome",headless=True,args=["--disable-background-networking","--disable-sync","--disable-features=MediaRouter"])
        rows=[]
        for ident,path in PAGES.items():
            row=observation(browser,ident,path)
            rows.append(row)
            print("PILOT_RENDER "+json.dumps(row,ensure_ascii=True,separators=(",",":")),flush=True)
        browser.close()
    observed=sum(r["status"]=="OBSERVED" for r in rows)
    print("RENDER_SUMMARY "+json.dumps({"attempted":len(rows),"observed":observed,"article_scoped":sum(r.get("scope") in ("article_id","builder_content") and r["status"]=="OBSERVED" for r in rows),"positive_edges":sum(len(r.get("observed",[])) for r in rows if r["status"]=="OBSERVED"),"absence_verified":False,"content_sha_bound":False}),flush=True)
    return 0 if observed==len(PAGES) else 1
if __name__=="__main__":
    sys.exit(run())
