# P5D trusted collector boundary — QA proposal, no provider activation

P5C HTTP isolation remains partial until diagnostic CI run47272908309 is reviewed. This document prepares the trust boundary only, and is not permission to run a collector.

## Producer and consumer
The producer is a separately authorized server-owned GSC collector, never the Studio request. The consumer is read-only and must not use OAuth, refresh tokens, network, write cache, or start jobs. Live producer identity, private storage path, public verification key and key rotation/revocation procedure must be independently approved before activation. QA uses disposable signing material only; never store private production keys, tokens or raw GSC rows in GitHub.

## Evidence envelope
Use a versioned manifest with exact property, fixed pilot71152 route, collection time, request SHA256, response SHA256, producer key ID, explicit environment and signature over exact manifest bytes. Use a standard library signature verification algorithm (proposed Ed25519, subject to runtime availability). Signature authenticates the approved producer, not Google directly. Bind observed response aggregation metadata, actual request parameters, collection time and current article identity; never infer historic body identity. Request scope query/page, web, final, one exact page, cap5000, Pacific-date window 7–90 days with >=3 day reporting lag. Keep P4C schema/freshness/row validation and P5B synthetic-only boundary. QA and live trust roots must be distinct; synthetic input can never be accepted as live evidence.

## Release gates
Fail closed for unknown producer, unknown schema, invalid signature, revoked key, digest mismatch, wrong environment/property/route, future or stale timestamp, oversized file, missing response aggregation, invalid counts, duplicate pairs and unsupported key algorithm. No raw query/response, credentials or private path in UI or logs. Missing snapshot stays unknown. No demand, semantic, factual, safety or execution clearance; NO_OP only. Validate public exposure, filesystem ownership and trusted path on actual hosting before storing real rows. Do not weaken P5C HTTP gate on ambiguous failure. No production changes, OAuth change, Cron, database, MCP or AI call in this phase.
