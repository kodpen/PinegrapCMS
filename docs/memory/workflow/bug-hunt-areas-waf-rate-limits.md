---
name: bug-hunt-areas-waf-rate-limits
description: The bug hunt in the WAF and rate limits (2026-12-01, PR #12691): the two faults fixed, what was read clean and what was seen and left
---

## Which area was it?
- `waf.php`: the rate counters, `waf_run()`, the rate handlers, offences and bans, the IP lists and matching, the client address and proxies, the bot policy, the country rule, exclusions, the in-flight cap, `waf_deny()`.
- Around it: the ban shield in `includes/db_guard.php`, the sign-in throttle and question in `includes/fn/auth.php`, `includes/settings/firewall.save.php`, `view_waf_log.php`'s actions, `includes/api/ratelimit.php`, the MCP door, device pairing, the form and E-mail a Friend limits, every `waf_rate_*` caller's subject and window.

## What was fixed?
- A sign-in lockout ended at the next clock boundary of its length: the lock bucket was a `waf_rate` window (`now - now % lockout`), so an hour's lock opened at 10:59 ended at 11:00 and a guesser timing failures lost little. It now holds from the failure that closed it (`waf_rate_hold()`, `waf_rate_hold_state()`, `waf/waf-login-throttle.md`). Test: `tests/login_lockout_hold_test.php`.
- Opening a Workspace guest link was counted on the raw address: each IPv6 address of one sender had ten tries a minute, and a private address shared behind an unlisted proxy held every guest to one allowance. It now asks `waf_ip_is_counted()` and counts `waf_ip_subject()` (`waf/waf-counter-subjects-and-endpoints.md`). Test: `tests/rate_subject_call_sites_test.php`.

## What was read and found clean?
- Every other `waf_rate_*` caller counts the subject; windows over an hour are only `cfr`, `eaf`, `epo`, `epn` (the e-mail preferences page's address confirmation mail) and `shipmail` (guest parcel lookup failures per e-mail, `commerce/guest-shipment-lookup-limits.md`), all in `waf_rate_long_scopes()`.
- CIDR and wildcard matching, prefix validation, the X-Forwarded-For walk, the vendor header per proxy, the shield's copy of both, the own-address and country save guards, Release and Allow clearing offences, the atomic ban statement, the beacon and queue buckets, the API and device per-minute limits, the pairing failure count.

## What was seen and left?
- The signature scan skips any session, a member's too (`waf_run()`, `waf_user_is_authenticated()`), while the rate limits spare staff only: a question of behaviour, not fixed here.
- `csp_report.php` runs without the shield or `waf_run()`, so a banned address may still post reports; the file is capped at 500 groups.
- `waf_country_staff_signed_in()` reads role < 3, not `waf_user_is_staff()`: as `waf/waf-country-panel-exemption.md` records.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/waf/waf-login-throttle.md
