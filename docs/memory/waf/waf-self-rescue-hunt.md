---
name: waf-self-rescue-hunt
description: Firewall self-rescue and self-lockout guards hunt (#17019): unban range key masked, unban address normalised, list entries without spaces around the slash; what read clean; issue left open
module: waf_rescue
---

## What was fixed?
- `php waf_unban.php 2001:db8:1:2:abcd::/64` (an address copied with /64 added) or `::ffff:203.0.113.0/120` found no row: `pg_waf_unban_entry_key()` compared the packed base as written, while an automatic ban stores the /64 with a zero host part. Now the key is the network (base masked to the prefix, a mapped range as its IPv4 range).
- `php waf_unban.php ::ffff:203.0.113.7` cleared the offence counters under the mapped spelling, not under `203.0.113.7` where they are kept, so a ban could come straight back when no row covered the address. `pg_waf_unban_parse_args()` now normalises the address (`waf_ip_normalize()`).
- A block entry typed `203.0.113.0 / 24` was stored with its spaces: the firewall enforced the range, the ban mirror (`pg_ban_shield_block_entry()` splits on spaces) only the address 203.0.113.0. The save and the own-address guard now read both lists through `pg_waf_list_entries()`, which writes a range without spaces around its slash; a list posted as an array is read as empty instead of raising a TypeError.
- Tests: `tests/waf_self_rescue_test.php`.

## What read clean?
- `pg_waf_own_address_blocks()`: CIDR, wildcard, `*.*.*.*` on IPv6, `::/0`, mapped and upper-case IPv6 entries, leading zeros (refused by `waf_valid_ip_pattern()`), spaces; the address comes from `waf_client_ip()` (proxy headers only from listed proxies); the allow list wins as it does in `waf_run()` and the mirror's `A` lines.
- `waf_unban.php`: 404 before `init.php` for any SAPI but cli; the usage on wrong arguments (exit 2); rows deleted by entry and source; offences cleared for each row and the target and its /64; `waf_ip_lists(true)` and the mirror rewritten at once. No other ban cache exists (no APCu).
- The sign-in lock: an allow-listed address has no address subject, so neither the guard nor the failure count reaches it; the account subject still counts (decided, `workflow/decisions-made-waf.md`). `waf_unban.php` does not clear the sign-in lock: by the same decision Allow and the allow list are its release.
- The save refreshes the mirror after writing (`pg_waf_save_refresh_mirror()`); a refused save writes nothing.

## What was left open?
- #17014: the guard judges the address the request came from under the stored Trusted Proxies; a save that lists a proxy (or removes one) changes which address the next request is judged by, and a block entry covering that new address passes.
