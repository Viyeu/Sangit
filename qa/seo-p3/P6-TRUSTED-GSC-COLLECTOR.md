# P6 — trusted Search Analytics collection gates (2026-12-04)

Status: QA candidate only. No live GSC, token access, credential movement, production runtime changes, claim archive import or scheduling. P4/P5 QA1436/1436 retained; private storage/server aliases remain BLOCKED pending hosting confirmation.

## Source review
- Production class-gsc-client.php SHA bf5be13ed98fe8288540431176de8d96cd3f96298c8c365298b29049b253af79: query() returns only rows, not exact response bytes or responseAggregationType; access_token() can update auth status, refresh lock and connection options. Do not invoke that path as an implicitly read-only evidence operation. Preserve existing API and behavior.
- Production class-p4c-gsc-observation.php SHA bfc65d2cc03b33fa5f30a07d3cf998145fa882af2a36ebab6ab8302924a8f8a5: strict property/query-page/web/final/byPage, PT dates, 7–90 days, >=3 calendar-day lag, 24h observation freshness, partial coverage, duplicate rejection, NO_OP. Reuse existing validator, not separate query/page totals.
- P5B/P5D are synthetic-only validators. No QA fixture, signature, or public-key registry becomes live evidence.

## P6A — fixed synthetic contract
Files p6a-collector.php and test-p6a-collector.php. One fixed pilot ID71152 and exact URL, property https://sangit.vn/, 28 Pacific days ending three calendar days before collection, query/page, web, final, auto request aggregation and byPage response aggregation, exact page filter, startRow0, rowLimit1000. One synthetic transport invocation; no retry, no redirects, 15s/1MiB limits expressed as mock contract, not real timeout or stream enforcement. Request and response byte digests; strict compact fixture JSON to reject duplicate members, null/object rows, foreign pages, duplicate pairs and invalid metrics. P4C reused. No raw queries/response output, no live eligibility, no producer authenticity, no full coverage, no intent/fact/demand/execute clearance. Explicit QA constant required; no real transport implementation. CI run47293622655 on PHP7.4/8.3/8.4; status must be read from actual logs before acceptance.

## P6B — offline live-shaped response parsing and receipt protocol
Implement separately and test on synthetic realistic Google JSON (including formatting, escapes, repeated keys, omitted rows, error envelopes, cap, invalid UTF-8, numeric types, truncation). Do not require compact canonical encoding of actual provider response bytes. Bind exact outgoing request and received body, request start/end, collection timestamps, property, status, response media type, transport result and article observation. Fail closed on unsupported response. No provider connection in QA.

## P6C — credential boundary / transport
Prepare a separate production candidate, disabled by default; only an explicit authorized read-only Search Analytics query on the fixed property/URL, valid already-issued server-side token, no implicit refresh and no auth-status/option writes. If token expired or property mismatches: BLOCKED. Existing refresh mechanism is a separate owner-approved action if needed, never silently invoked. Fixed HTTPS endpoint, TLS validation, no redirects, bounded actual bytes/time, no credentials in artifacts, errors, logs or UI. Test WP HTTP filters against a disposable instance; never call Google in CI. Verify official API contract before live release.

## P6D — producer and storage trust
Define live-specific manifest and signing domain; trusted server-owned key registry and explicit producer/version identity, validity/revocation, exact request/response digests, snapshot freshness, article binding, unique collection ID and replay policy. Never use QA keys for production; signatures establish collector provenance, not factual correctness or Google-issued signature. Separate key provisioning approval and verified private storage required. Preserve no-complete-coverage/NO_OP and all decision gates. No automatic import while storage BLOCKED.

## P6E — one pilot review / integration
Separate release approval and preflight for source only, then separate authorization for one real collection; store only after security gates pass, validate exact request/response, independent evidence of no data writes and no extra requests; display bounded counts/provenance in existing admin, no raw search queries. Regression and mobile-first E2E. No Safe Content resume, no content modification, no GSC indexing submission, no new cron, no OAuth scope changes.

## Release gates
Hosting response remains required for all-vhost/server alias isolation. QA PASS is not live PASS. Retain prior inventory, semantic, factual, demand, Node20 and admin WARN/BLOCKED; no changes to P4/P5 deployed files. Update production STATUS only via approved Safe Write checkpoint when evidence is available.
