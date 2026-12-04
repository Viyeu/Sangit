# P5 evidence source boundary — QA design, 2026-12-04 ICT

## P5A Claim source
Fixed local archive claim-observed.json, exact SHA-256 2478d04e43fb730bb5a3226a8093d02f8c8a520b0158bf96e283f9c534a89ba2, capped at 64 KiB. Bind to current observed article ID, route and body hash through P4D. Historical selected claims only: 71152=7, 71211=5, 71080=7. No fresh source retrieval, completeness, safety or price clearance. Missing remains unknown; mismatch fails closed. Internal archive is not a UI response. Before any deployment place artifact in a non-public server-owned location and test access denial and exact byte integrity; no runtime integration authorized yet.

## P5B GSC source — BLOCKED for live strict read-only
Read-only source inspection:
- includes/class-gsc-client.php SHA bf5be13ed98fe8288540431176de8d96cd3f96298c8c365298b29049b253af79. query builds dimensions/rowLimit, but no explicit final dataState/type/byPage contract; access_token may persist refresh/auth status and lock.
- includes/class-search-console-insights.php SHA e0f8adf44ee61a98b5a1a3594f3591325e92f5ff97327710db1d630dca47ca41. Existing query/page report path writes snapshots/transient; derived reports are not raw provenance.
- mu-plugins/sangit-wp-bridge-keyword-research.php SHA bd0253d8069fc4464b97d88450db72bbccff40868e4b991c0949b55983feb428. Separate query/page cache is not a query-page pair snapshot; cold path can call API and write cache.

Do not use these live paths from pilot. Do not synthesize missing response metadata or reconstruct paired rows from independent query/page totals. Design a separate authorized collector outside the review request; exact property https://sangit.vn/, dimensions query/page, web, final, byPage, 7–90 Pacific-calendar days with reporting lag >=3 days, cap5000. Preserve observed response aggregation metadata, collection time and exact request/response digest; separately identify producer/provenance and artifact integrity. Any token refresh, cache write, provider request or storage change needs separately scoped approval. QA initially uses explicitly synthetic envelopes and existing P4C tests, not actual GSC evidence. Zero/absent rows never establish lack of demand.

## Release gates
No runtime deployment or provider activation. Verify tamper, stale, missing, wrong property/dimension/route, duplicate row, malformed metrics, changed content, scope and privacy. Keep NO_OP and all clearance flags false. No automatic expansion beyond pilot71152. Existing P4J Android result manual PASS is not live performance/DOM/network/SQL or full E2E proof. Preserve Safe Content STOPPED and all WARN/BLOCKED.
