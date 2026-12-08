---
name: bug-hunt-areas-request-scheme
description: Bug hunt of HTTPS behind a proxy (includes/fn/request_scheme.php, 2026-12-08): what read clean, issue #14520 for the IIS X-Rewrite-URL address, what was left and why
module: request_scheme
---

## What was read?
- `includes/fn/request_scheme.php` and `tests/request_scheme_test.php`, plus the callers of `pg_forwarded_https()` and `pg_https_peer_trusted()`.
- The callers: `check_if_request_is_secure()` (`core.php` and the copy in `get_file.php`), the Secure Mode block of `init.php` and `get_file.php`, HSTS in `waf_send_security_headers()`, the Firewall screen's offer and the `firewall.save.php` guard, `test_secure_mode.php`, `pg_request_is_https()` and its cookie and `require_https` callers (API, OAuth, MCP), and the page cache key.

## What read clean?
- The parser: the first value of X-Forwarded-Proto, the first element of Forwarded (a quoted comma is kept), and each vendor header alone. A forged header changes only the answer to the request that sent it: the visitor is not redirected, the Secure cookie is dropped, or the request lands on its own cache key.
- The peer check: an IPv4 peer in `::ffff:` form, a list entry that names a header, and Cloudflare ranges without a list entry are all handled. Loopback and private peers are not trusted unless listed.
- `get_file.php` is reached only through the router, so `waf_setting()` is always loaded and Trusted Proxies is read there.
- The offer: every offered entry makes its peer trusted once saved (existing test).

## What was found and where did it go?
- On IIS, a client-sent `X-Rewrite-URL` still replaces the address the router serves, past the firewall and into a CDN copy. The IIS URL Rewrite module that `server_config.php` configures never sets that header. Issue #14520: the fix drops the ISAPI_Rewrite reading, which needs the architect's word.

## What was left, and why?
- A forged header behind a trusted proxy that passes it through: "one header is enough" is the rule in `platform/proxy-https-trust.md` (the Cloudflare Flexible to nginx case). Only the sender's own request is affected.
- A `100.64.0.0/10` peer (Alibaba SLB, Tailscale) is offered nothing, as a public peer is. The advice to list its address ranges by hand fits a load balancer that changes address. Offering one address could turn Secure Mode on and then lock the site out.
- `tsm_detect_proxy_ssl_header()` in `test_secure_mode.php` does not trim the way the parser does. Web servers trim header values, so no request was found where the two disagree.
- Chained `X-Forwarded-Port` or `X-Forwarded-Ssl` values and a `CF-Visitor` with spaces: no proxy is known to send them.

Related: docs/memory/platform/proxy-https-trust.md, docs/memory/platform/x-rewrite-url-iis-only.md, docs/memory/workflow/bug-hunt.md
