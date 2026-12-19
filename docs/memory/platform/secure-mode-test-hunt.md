---
name: secure-mode-test-hunt
description: Bug hunt of test_secure_mode.php and the HTTPS decision (2026-12-18): joined single-value headers, the header the page names, its language, the lockout release over plain HTTP; what read clean.
module: request_scheme
---

## What was fixed?
- A header a proxy sets to one value, set again by a second hop, arrives joined by the web server: `X-Forwarded-Ssl: on, on`, `X-Forwarded-Port: 443, 80`. `pg_forwarded_https()` compared the whole value, so the request was plain http: Secure Mode on redirected it again and the test page said "did not arrive over HTTPS". Now the first value is read, as in `X-Forwarded-Proto`.
- The test page named the deciding header with its own copy of the parser (`tsm_detect_proxy_ssl_header()`, other order, `empty()` on `X-ARR-SSL: 0`): it could show an empty name where the parser said https. It now shows `pg_forwarded_https_header()`, the parser's own answer.
- The page spoke English on a Turkish site: the language lives in the database, which it does not read, and `config.php` names none. `pg_software_language_without_database()` (`software_languages.php`): `ENFORCEMENT_SOFTWARE_LANGUAGE`, `DEFAULT_SOFTWARE_LANGUAGE`, else the browser's offered language, as the installer picks one.
- Over plain HTTP the page showed no way out. A site whose certificate stopped working after Secure Mode was turned on is reached only that way; the `REQUIRE_SECURE_MODE` release note now shows there too (not on a direct-TLS page).
- Tests: `request_scheme_test.php` (joined headers, header names), `software_languages_test.php`, `secure_mode_offer_test.php`.

## What read clean?
- `init.php` and `get_file.php` redirect blocks: same predicate, 302, stored hostname, `pg_uri_ascii()` on the address with its query string; the loop guard answers 500 when a proxy claims https from an untrusted peer.
- `pg_https_peer_trusted()` with an IPv4-mapped peer (`::ffff:162.158.1.1`, `::ffff:10.0.0.5` against `10.0.0.5`): trusted, as `waf_ip_matches()` compares packed addresses.
- HSTS (`waf_send_csp_header()`) and `check_ssl_status()` ask `check_if_request_is_secure()`. The test page's Turkish strings all exist.

## What was left?
- The loop-guard 500 text says "List the proxy there, or turn off Secure Mode" while every panel page answers 500; naming the test page or the file release there touches the owner rule that no screen names a file constant as the fix (`workflow/decisions-made-product-19.md`).
- `get_file.php` sets `session.cookie_secure` from `URL_SCHEME`, `init.php` from `pg_request_is_https()`; no visible fault found.
