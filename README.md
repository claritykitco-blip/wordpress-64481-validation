# WordPress Trac #64481 — candidate validation

This is an isolated test repository for a public, experimental, opt-in REST API Fetch Metadata defense-in-depth proposal. It is not a production plugin, not an official WordPress release, and does not claim an exploitable vulnerability. No websites or real accounts are tested.

- Public Trac discussion: https://core.trac.wordpress.org/ticket/64481
- Exact candidate: https://github.com/claritykitco-blip/wordpress-develop/commit/5ef08edd69fa5a743073c01391fd1fe49b0ed997
- Validation workflow: PHP syntax, isolated PHP assertions, independent Python decision vectors, parity between prototype and actual candidate, then the official WordPress reusable PHPUnit workflow (REST API group), including six isolated HTTP dispatch scenarios. The changed files are also checked by WordPress PHPCS.
- Standard public GitHub-hosted runners only; no secrets or paid compute. No upstream change is made by this repository.

The candidate preserves the existing nonce, authentication and authorization checks, is off by default, and leaves route-level opt-in to maintainers. The implementation and tests were drafted with AI assistance, and results and human review are required before upstream submission. Do not deploy the candidate. A green check is not independent proof of security or WordPress acceptance.

Local isolated checks: `sh tests/run-tests.sh`. The real WordPress suite is separate and executed in a disposable runner.
