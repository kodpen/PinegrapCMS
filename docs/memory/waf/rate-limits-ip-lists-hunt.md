---
name: rate-limits-ip-lists-hunt
description: Firewall rate limits and IP lists hunt (#15932): script names compared without case, wildcard parts past 255 refused at save, what read clean, issue #15933
---

## What was fixed?
- On a server whose file system ignores case (IIS, macOS), `/Reset_Password.php` runs `reset_password.php`, but `waf_script_name()` kept the written case and the script lists are lower case. A GET of a sensitive script spelt in another case skipped the sensitive allowance (30/min) and the ceiling on open requests; `/API.php` skipped the api.php allowance (180/min), leaving only the global 300/min.
- Now `waf_script_name_from()` and `waf_names_script_in()` lower-case the script name (and the IIS rewrite's path segments). A list passed to `waf_names_script_in()` must be lower case. On Linux a wrongly cased name is a 404 before PHP runs, so nothing changes there. Tests: `tests/waf_script_case_test.php` (#15932).

## What did save let through?
- `waf_valid_ip_pattern()` judged the IPv4 wildcard form by shape only, so `999.1.1.1` or `10.300.*.*` was stored and never matched. Now each part is `*` or 0–255 without a leading zero (`010` is refused: the matchers compare parts as text and never meet it). Only save changes; stored entries match as before. Callers: Settings firewall IP lists, the API application's Allowed addresses, maintenance allow list, `waf_unban.php`. Tests: `tests/waf_ip_pattern_test.php`.

## What was left open?
- #15933: `waf_is_excluded()` returned before the allow and block lists in `waf_run()`, so an excluded path served a hand-blocked address whenever the ban shield could not judge the visitor (an X-Forwarded-For-only trusted proxy, a stale mirror). Fixed: the lists are asked first (`waf-path-exemption-and-robots.md`).

## What read clean?
- `waf_ip_matches()` / `waf_ip_in_cidr()` and the shield's `waf_ip_matches_simple()`: /0, /32, /128, mixed-case and compressed IPv6, IPv4-mapped addresses and ranges, a prefix past the family's length (clamped; refused at save by `waf_valid_ip_pattern()`), a non-numeric prefix, `::/0` not covering IPv4, the all-wildcard covering IPv6.
- `waf_client_ip_resolve()`: proxy headers only from Cloudflare edges or a listed proxy; the X-Forwarded-For walk from the right stops at the first non-address; a spoofed header from an unlisted peer is ignored.
- `waf_rate_record()`: one atomic upsert, the count read back through `LAST_INSERT_ID(expr)`; the window resets on the clock boundary; `> $limit` lets exactly the limit through.
- Allow-listed addresses return before every counter in `waf_run()` and are never given an offence (`waf_register_offence()`); a /64 ban steps down to the address when an allowed one is inside.
- Every refusal goes through `waf_deny(429)` (or the beacon's 204 / queue's 429 by design); the in-flight cap fails open on its own errors.
