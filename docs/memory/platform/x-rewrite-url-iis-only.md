---
name: x-rewrite-url-iis-only
description: X-Rewrite-URL chooses the request's address only on IIS when REQUEST_URI is the running script (the ISAPI_Rewrite shape); else a client header could replace it
---

## Where is the request's address read?
- `pg_request_uri_from_server($server)` in `includes/fn/request_scheme.php`, pure (test `tests/request_uri_test.php`). Every reader goes through it: `get_request_uri()` (`includes/fn/forms.php` and its intended copy in `get_file.php`, both one line), `router_get_request_url()` (`router.php`, which builds `REQUEST_URL` from it) and `pg_proto_link_request_uri()` (`includes/fn/prototype_links.php`, the prototype's Secure Mode redirect).
- `router.php` and `prototype.php` load `request_scheme.php` themselves, defining `PG_FUNCTIONS_DIR` first if needed, as the router's other module loaders do; `get_file.php` and `functions.php` already loaded it.

## What does it choose?
- `HTTP_X_REWRITE_URL` only when `pg_request_uri_rewrite_header_counts()` holds: `SERVER_SOFTWARE` contains `IIS`, the header is not empty, and the path of `REQUEST_URI` (query cut off, compared without case) equals `SCRIPT_NAME`. Else `REQUEST_URI`; else `PHP_SELF` plus `?QUERY_STRING` when there is one.
- Architect (2026-12-08): ISAPI_Rewrite sites keep working and the header stops choosing the address everywhere else. ISAPI_Rewrite leaves the rewritten target (the router's script) in `REQUEST_URI` and the pretty address in the header; the IIS URL Rewrite module, which the product's `web.config` uses, leaves the pretty address in `REQUEST_URI`, so there the header is never read.

## Why not on every IIS request?
- On Apache, nginx, LiteSpeed and the built-in server nothing sets the header but the client, and the IIS URL Rewrite module neither sets nor strips it. Read first, `curl -H 'X-Rewrite-URL: /other-page' https://site/` made the router serve `other-page` at `/` (a CDN would cache it under `/`), and the firewall's rules on `REQUEST_URI` checked an address the router did not serve. Fixed on the other servers by #7587 / #7953, on IIS by #14520: now it serves `/`.

## What does the firewall see?
- `waf_collect_targets()` (`waf.php`) repeats the three-condition test in place (it loads no `functions.php` code) and, when it holds, scans the header's value as the target `REQUEST_URI:X-Rewrite-URL`, which every rule scoped to `REQUEST_URI` checks. Test: `tests/waf_scan_targets_test.php`.
- The firewall's path-scoped parts (exemptions, endpoint limits) keep reading `REQUEST_URI`: on that request they see the script's address, as on every ISAPI_Rewrite site. Not changed.

## What is left?
- A direct call of the router's own script with the header still has the ISAPI_Rewrite shape and is served the header's address; the answer is at the script's address, never a page's, so no page's cached copy changes.
- `includes/oauth/server.php` `pg_oauth_request_resource()` still tries `HTTP_X_ORIGINAL_URL` and `HTTP_X_REWRITE_URL` before `REQUEST_URI` for the resource address it names; only the path is used and it is not a routing decision.
- `pg_proto_link_redact_server()` still redacts the header's value: a token in it must not reach a log whatever the server.

Related: docs/memory/platform/proxy-https-trust.md, docs/memory/core/get-file-shared-code.md
