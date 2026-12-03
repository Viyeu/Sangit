# SangIT SEO P2B QA (isolated)
Branch qa/seo-p2b only. No deployment, WordPress bootstrap, database, production credentials, or external site requests from tests. No custom Actions secrets are required. PHP 7.4 is legacy compatibility testing only (not recommended for production).

The three binary candidate parts are an exact tar.xz snapshot of the 11 reviewed files from sangit-seo-p2b-offline-qa.zip; splitting is only for reliable transfer. Candidate source bytes are unchanged. Archive SHA256: 6ecb95c7a71df3f648445c9ceebe52e73ad30940584458e2c502ad697012ef3c. Each file is independently checked against SHA256SUMS before test execution, and again after tests.
Local reproduction in a clean CLI environment with dom/xml/libxml/mbstring:
```sh
cat qa/seo-p2b/candidate.part0[123] > /tmp/seo-p2b.tar.xz
echo '6ecb95c7a71df3f648445c9ceebe52e73ad30940584458e2c502ad697012ef3c  /tmp/seo-p2b.tar.xz' | sha256sum -c -
mkdir -p /tmp/seo-p2b-qa
tar -xJf /tmp/seo-p2b.tar.xz -C /tmp/seo-p2b-qa
(cd /tmp/seo-p2b-qa && sha256sum -c "$OLDPWD/qa/seo-p2b/SHA256SUMS" && php seo-p2a/pilot.php && php seo-p2b/test-pilot-collector.php && php seo-p2b/test-native.php)
```
Existing regression harness includes nested tests; do not sum repeated executions as distinct cases. The fallback-only assertion is intentionally conditional on the absence of DOM. Native exit 77 is BLOCKED, not PASS. The actual pilot HTML is a public article fixture, not complete rendered graph evidence. All observations remain positive-only. No orphan or automatic link claims, no authorization for production deployment. 
