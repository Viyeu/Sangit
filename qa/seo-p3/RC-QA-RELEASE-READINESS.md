# SEO QA release readiness — 2026-12-04

Disposition: QA RELEASE CANDIDATE / PRODUCTION RELEASE BLOCKED. Not a deployable plugin package. Existing production SEO runtime remains unchanged.

## Accepted QA
P4–P10 and security rehearsal 2819/2819 distinct assertions. P8 total138, P9 total105, P10 total168, release security57. CI47303213762 native/browser SUCCESS3/3; CI47303382636 security SUCCESS3/3; CI47303547428 native inventory/transport regression SUCCESS6/6; CI47303759584 SHA manifest and offline regression SUCCESS3/3. RC-QA-SOURCE.sha256 pins 32 selected files (not complete deployable artifact). Prior Node20 warning retained.

Local wire TLS QA CI47304432327 SUCCESS3/3, 13/13 per PHP7.4/8.3/8.4 =39/39; cumulative2858/2858. Exact SHA wire-transport-qa.php 21e3c5be898caf3f83dbb93c19e038e619f2876e111354533740fcb39e53353e, wire-fixture.py 0c4db634f128daeb47bf7eba36e84f4ea5d51cd5782506d1ea4983e1df00c4ac, test-wire-transport-qa.php 730b27fa0d18ef239f87e40977e744920fb33e8ecec65bdf5442d7d7428de099. Loopback-only cURL TLS with local CA, synthetic token, exact request/response bytes, wrong CA, redirect denial, stream cap1MiB, incomplete response, encoding, length, 401 and measured timeout failure. Separate test harness, not integrated with P6C WP transport and not Google or hosting TLS verification. No external provider call. No real credentials or keys.

## Production review
cPanel domains.list returned main sangnetaz.com, addon sangit.vn, subdomain staging.sangit.vn, no parked domains. Prior owner screenshot listed sangit.site as fourth configured domain. Discrepancy unresolved; not evidence of deletion. AZDIGI ticket198141 attestation retained. Independent alias inventory and all-root realpath verification still blocked. No DNS changes.

Bounded project_search for http_api_debug, http_request_args, pre_http_request: mu-plugins and wordpress-seo-autofix each160 files scanned per query, all truncated, zero matches; sangit-wp-bridge28 files per query, not truncated, zero matches. Other plugin/theme/core and runtime hook registrations not audited. fast_search returned search_args for both initial scopes. No claim of complete absence of token logging. GSC client source unchanged; token refresh has persistent side effects; no production credential read. Production HTTP200, Bridge signed HEALTHY27/27, Studio and GSC client SHA unchanged.

## Required next gates
1. Reconcile domain listing with current cPanel Domains and obtain actual server alias/canonical-root evidence (provider-level access required).
2. Live transport design review: use existing approved authorization boundary, full runtime HTTP hook/logging review, no implicit token refresh; explicit approved single fixed query, bounded TLS/completeness. Local wire rehearsal does not authorize Google connectivity.
3. Trusted production signer/key registry and independent durable restore anchor with controlled backup lifecycle; no QA keys or fixtures imported. Private storage release remains blocked.
4. Actual semantic/factual/search-need evidence; native WordPress concurrency and durable backup compensation with all hooks/cache effects accounted for. P9B only isolated draft; P10 dashboard fixture only. Separate release approval and source preflight. No runtime/database/Cron/OAuth/permission/MCP changes; Safe Content STOPPED. Do not sign or deploy this QA branch as a production plugin.
