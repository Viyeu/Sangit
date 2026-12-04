# P6I live observer and credential boundary — 2026-12-04

## Evidence and disposition
Owner supplied two Android screenshots at 17:15 ICT of the deployed Studio diagnostic report. Manual live report displayed all 13 fixed hooks, four callbacks, nine zero-count hooks, no displayed truncation. This is one authenticated admin request, not a captured network trace, not proof of absence of other runtime observers or credential logging.

- all: mu-plugins/sangit-db-sync-diagnostic.php:100 priority10, SHA ea7792eecf6178a8a28edbb6031c7ca69003ddad4e3cbcebd466995092db0627. on_any_hook(tag), registration accepted_args=1; records hook names/timing and invokes diagnostic boundary/milestone checks, not direct HTTP header input. Transitive diagnostics and logging remain a separate review.
- pre_http_request: plugins/sangit-ai-business/modules/afp-hardening.php:96 priority10, SHA 5b96dba1565e4ea36adae0ceadcf8f571143e516829080a30e713b71e4b4d176. Exact graph.facebook.com host gate precedes header processing, returns original preempt for Google.
- http_api_curl: plugins/woocommerce/includes/class-wc-https.php:131 priority10, SHA 9a3832bdb18a5acd77d45c8050e753c0cb9de9a67b61d99494b1e61150e55446. Changes TLS version only for matching PayPal URLs; no header processing in inspected callback.
- http_request_host_is_external: wp-includes/http.php:683 priority10, full cPanel source read, allowed_http_request_hosts validates redirect host. No direct credential processing.
- Nine zero-count hooks: http_request_args, http_api_debug, http_response, https_ssl_verify, https_local_ssl_verify, requests-requests.before_request, requests-requests.before_redirect, requests-requests.before_parse, requests-requests.after_request.
No direct GSC token logging identified in the four inspected callback bodies. No provider request, token read, callback execution for testing, or plugin disablement. Other hooks, dynamic registrations, transitive calls, server/PHP logging, proxy/APM and credential paths not cleared. Preserve all prior WARN/BLOCKED.

## Proposed minimal production architecture (design only, approval required)
Keep deployed class-gsc-client.php and existing authorization flow unchanged. Existing access_token() can refresh credentials, acquire locks, and update options; query() passes Authorization through the WordPress HTTP stack and loses exact response bytes. Do not use these methods for a strictly read-only collection. Existing OAuth scope is not changed here.

Prefer a narrowly scoped dedicated server-side transport boundary, reviewed against actual hosting policy. A direct cURL transport could avoid passing credential-bearing request arguments through WordPress HTTP filters, but is NOT approved or implemented here and does not provide process-level isolation, protect against privileged plugins, PHP instrumentation, proxy configuration, debug logging or compromised host. Do not circumvent network/security policy or silently fall back to raw cURL. If isolation cannot be verified in shared PHP runtime, use an independently operated collector with its own authorized credential lifecycle and restricted service identity; credential transfer, new grant, secret provisioning and service setup require separate approval. Do not copy current WordPress tokens into VPS/GitHub/ChatGPT.

Proposed one-use flow:
1. Operator authorizes exactly one fixed Search Analytics query, pilot71152, property https://sangit.vn/, exact canonical request and expiry, no arbitrary URL or query input. Existing authorization verified server-side, no implicit refresh, no returned token/config. Expired/missing grant => BLOCKED.
2. Fixed HTTPS Google endpoint; verified TLS hostname/CA, no redirects, explicit proxy/egress policy, bounded connect/total time and streaming response, validated completeness and content type. Fail closed on unexpected encoding/length or errors; no debug/verbose, raw errors or credential-bearing URLs. No retry, no indexing submit, no writes to existing OAuth state. Approval for any real provider query separate from source deployment.
3. P6B response contract must be independently reviewed for live bytes (synthetic guards not removed by substitution). Bind exact request/response digests and observation metadata, redacted projection only. No raw queries in UI/logs.
4. Independent production signer and registry, separate durable anti-rollback anchor and approved recovery. P6H local same-user QA is not sufficient. One enforced admission/read boundary. No real evidence storage until canonical roots/aliases, hosting access, key lifecycle and replay gates verified.
5. Separate operator release decision, with all earlier facts/need/semantic/concurrency gates intact. No Safe Content resume.

## Acceptance gate order
A. Provider reconciling domain listing (sangit.site absent from parked list) and actual canonical document roots / Alias / ScriptAlias / symlink isolation. Existing AZDIGI ticket198141 attestation and manual canary PASS retained, not independent full alias proof.
B. Review actual hosting TLS/cURL/proxy/egress and logging policy without secrets, runtime observer report only scoped PASS. Choose credential boundary; authorize architecture before production candidate.
C. Provision production signer and independently controlled durable anchor with approved recovery, prove single admission boundary and storage isolation.
D. Separate source preflight and explicit one-shot live query authorization; no source deploy automatically runs query. No real evidence import without separate gate.
E. Verify actual outcomes before release. QA3232/3232 retained; no additional synthetic assertions claimed.

Production STATUS baseline abd16f19b6f1e5d5c5937f488319744b6e622de3850d5885d34e57319d22be83, HTTP200 signed Bridge27/27, Inspector/Studio/GSC source hashes unchanged, Safe Content STOPPED60/2207 changed0 failed0 disabled unscheduled cron inactive lock. No production runtime, database, Cron, OAuth, permission, MCP, signed core, GSC/AI/Facebook, credential read or evidence import. Design only, not live release clearance.
