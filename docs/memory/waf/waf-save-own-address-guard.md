---
name: waf-save-own-address-guard
description: Firewall and HTTPS save refuses a block entry covering the operator's address now or under the Trusted Proxies being saved (#17014)
module: waf_rescue
---

## What does the save refuse?
- A save whose block entries cover the operator's address while no allow entry as submitted does (`pg_waf_own_address_blocks()`): "Nothing was saved", the address and the covering entries named, checked before anything is written, like the country guard.
- Both lists are read by `pg_waf_list_entries()`, the save's own split (spaces around a range's slash removed, so the ban mirror reads the range the firewall enforces). Matching is `waf_ip_matches()`, so wildcards, CIDR, `*.*.*.*` (covers IPv6 too) and `::/0` count.

## Which addresses does it check?
- Two (`pg_waf_save_own_addresses()`): `waf_client_ip()`, under the stored Trusted Proxies, and the address the next request comes from under the list as the save stores it (typed list, Secure Mode offer, unlisted-proxy offer, through `waf_proxy_list_on_save()`).
- The second is resolved by `waf_client_ip_resolve_with($server, $proxies)` in `waf.php`. `pg_waf_own_address_refusal()` names the first address covered, the current one first.
- The save builds its Trusted Proxies list before the guard, only where the firewall's columns exist; otherwise the current address alone is checked.

## Why both (#17014)?
- Listing a proxy in the same save that blocks the operator's real address (an ISP range) passed, since the guard saw the proxy's address; the next request came from the real one and only `php waf_unban.php` got them back in.
- Removing a trusted proxy while a block entry covers the proxy's own address did the same the other way.

## Did waf_client_ip() change?
- No: `waf_client_ip_resolve()` asks `waf_client_ip_resolve_with($_SERVER, stored list)` and caches it per request, so every other caller gets the same answer; the proxy logic exists once (key rule: never copy it).

## How is it tested?
- `tests/waf_self_rescue_test.php`: own-address blocks, the save's two addresses and the refusal (proxy listed, proxy removed, unchanged, allow wins).
- `tests/waf_proxy_header_test.php`: `waf_client_ip_resolve_with()` under a given list.
