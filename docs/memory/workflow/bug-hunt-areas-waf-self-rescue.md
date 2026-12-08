---
name: bug-hunt-areas-waf-self-rescue
description: Bug hunt of the firewall self-rescue (waf_rescue.php, waf_unban.php, 2026-12-08): --all deleted the hand-written block row of a banned address; what read clean, what was left
module: waf_rescue
---

## Which area was hunted?
- `includes/fn/waf_rescue.php` (the own-address guard of the Firewall and HTTPS save, the `waf_unban.php` argument parsing, row choice and delete, the mirror refresh after a save, Release and where it returns to) and `waf_unban.php`; `waf.php` read only. Rules: `waf/waf-self-rescue.md`, `waf/waf-settings-save-and-release.md`.

## What did it fix?
- `php waf_unban.php --all` is documented to lift automatic bans only, but `pg_waf_unban()` deleted each picked row by its entry alone. The unique key is entry, list and source, so an address the operator had also blocked by hand lost that hand-written row: the attacker was let back in and the entry vanished from Banned IP Addresses.
- Fix: `pg_waf_unban_delete()` deletes by entry and source (`test_waf_unban_delete_keeps_the_other_source`). An address or range argument still removes both rows, as each is picked.

## What was read clean?
- The guard: same separators as the save (`[\r\n,;]`), same validation (`waf_valid_ip_pattern()`) and matching (`waf_ip_matches()`), checked before anything is written; the allow list wins at the ban shield too (it writes `A` lines) and in `check_banned_ip_addresses()`.
- `waf_unban.php`: 404 outside the CLI before `init.php`; init loads `waf.php`; offence buckets live in the `waf_rate` table, so the CLI clear reaches the web's counters; the IPv6 /64 subject of a ban e-mail parses as a range and matches its row.
- Release: deletes the `auto` row only, says so when none was found, and goes back to `settings_firewall.php#pgset-iplists` (the card's id) or the filtered log.

## What was seen and left?
- The guard judges the address this request resolves with the stored Trusted Proxies. A save that lists a new proxy and, in the same save, blocks a range holding the operator's real address is not caught. Rare; left.
- `waf_unban.php` runs only under `PHP_SAPI === 'cli'`; a host whose `php` command is the CGI binary answers 404. The memory names that check as the rule; widening it is a security call, not a hunt's.
