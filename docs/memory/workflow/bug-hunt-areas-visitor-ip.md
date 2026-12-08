---
name: bug-hunt-areas-visitor-ip
description: Bug hunt of reading the visitor's IP address behind a proxy or CDN (2026-12-08, PR #14549): orders, payment calls, submissions, ERP audit stored the proxy; erasure kept legal_acceptance
module: visitor_ip
---

## What was read?
- `includes/fn/visitor_ip.php` (a visit's address taken out after `config.visitor_ip_days`) and `tests/visitor_ip_test.php`.
- `waf_client_ip()`, `waf_client_ip_resolve()`, `waf_forwarded_for_client()`, `waf_proxy_client_headers()`, `waf_ip_subject()` in `waf.php` (held by an open PR that day, read only).
- Every `$_SERVER['REMOTE_ADDR']` read under `pinegrap/`, and the erasure's field list (`pg_privacy_erase_tables()`).

## What was fixed?
- Orders, form submissions, payment calls and the ERP audit log recorded the socket peer. Behind Cloudflare or a trusted proxy every order's and submission's IP was an edge address, and Authorize.Net, First Data, PayPal Pro, iyzico (start, refund, cancel) and the other providers got it as the buyer's address for their fraud checks.
- They now read `pg_auth_request_address()` (`core/site-log-client-address.md`). The order screen, the IP filter of the order and form reports and the Firewall log's "completed order from this address" sign now see the visitor.
- Erasing a person emptied the order's `ip_address` and the `order_documents` IP and browser, but kept both in `orders.legal_acceptance` (JSON `{types, ip, user_agent, at}`). It is now set to NULL (`core/personal-data-erasure.md`).

## What read clean?
- The pass plan and the UPDATE of `visitor_ip.php`: a table numbered from 1 again restarts, a visit still going on keeps its address for the grace day, an empty table settles.
- The proxy rules: Cloudflare's header only from its edge ranges, a listed proxy only through the header its entry names, the X-Forwarded-For walk from the right that stops at an unreadable entry, `::ffff:` written as IPv4, IPv6 counted per /64.
- Visitors, sessions, remember-me tokens, consent, legal document copies, signatures, chat, the API and Workspace guests already read `waf_client_ip()`.

## What was left, and why?
- The error log (`includes/fn/errors.php`) keeps `REMOTE_ADDR`: it can run before `waf.php` loads and is a diagnosis for the operator, not a record of the visitor.
- Rows written before the fix keep the edge address; nothing can tell the visitor back.
- `visitors.ip_address` is INET_ATON, so an IPv6 visit stores 0: known and written up in `visitors/visitor-counter-dedup-key.md`.

Related: docs/memory/core/site-log-client-address.md, docs/memory/waf/waf-trusted-proxy-headers.md, docs/memory/workflow/bug-hunt.md
