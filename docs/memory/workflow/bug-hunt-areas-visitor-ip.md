---
name: bug-hunt-areas-visitor-ip
description: Bug hunt of reading the visitor's IP address behind a proxy or CDN (2026-12-08): orders, payment calls, form submissions and the ERP audit log stored the proxy; what read clean, what was left
module: visitor_ip
---

## What was read?
- `includes/fn/visitor_ip.php` (the early removal of a visit's address) and `tests/visitor_ip_test.php`.
- `waf_client_ip()`, `waf_client_ip_resolve()`, `waf_forwarded_for_client()`, `waf_proxy_client_headers()`, `waf_ip_subject()` in `waf.php` (held by an open PR, read only), and every `$_SERVER['REMOTE_ADDR']` read under `pinegrap/`.
