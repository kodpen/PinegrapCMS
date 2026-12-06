---
name: bug-hunt-areas-waf-ban-notice
description: Bug hunt of the firewall ban notice e-mail (waf_notice.php, 2026-12-06): a ban queued twice made a burst of one address; what read clean, what was left
module: waf_notice
---

## Which area was hunted?
- `includes/fn/waf_notice.php`: the queue claim and drain of `pg_waf_ban_notice_send()`, the plan (`pg_waf_ban_notice_plan()`), its state file, the samples query, both mail bodies, the log links (`pg_waf_ban_log_search()`, `pg_waf_ban_log_url()`), and the queue side in `waf.php` (`waf_register_offence()`, `waf_ban_notice_line()`, `waf_ban_notice_parse()`). Rules: `waf/waf-ban-notice.md`.

## What did it fix?
- Requests already in flight when an address is banned each cross the threshold, and `waf_auto_ban()` returns the running ban's minutes for each, so the same ban was queued two or three times.
- The plan took the repeat for a second address: the operator got "the firewall banned 1 addresses by the rule …" and no e-mail for that rule for an hour, so a real second address went unreported.
- Fix: a line for an address whose ban is still running is now skipped and only another address makes a burst; the state keeps each ban's end time (`test_waf_ban_notice_plan_repeat_of_one_ban`, `test_waf_ban_notice_plan_new_ban_of_the_same_address`).

## What was read clean?
- Escaping: every value in both bodies through `h()`, `lang()` vars included; the subject line is plain text; parse refuses a subject that is not an address or a range.
- The samples query (`last_seen` is an integer, the ban row excluded, the URL masked), the link on `HOSTNAME_SETTING`, the unban command, the staff-language switch, the state file under one `flock()`, the drop while alerts are off or no recipient is set. No notice in Monitor mode: `waf_register_offence()` returns before a ban when not blocking.

## What was seen and left?
- The log link searches a substring: `203.0.113.7` also lists `203.0.113.70` and `11.203.0.113.7`-like rows. That is the Firewall Log search's matching (`waf_log_list.php`), not this file.
- A /64 whose second and third groups are zero (`2001:0:0:1::/64`) is searched as `2001:0:0:1:`, while its addresses are stored compressed (`2001::1:…`): the link finds none. Rare in practice; one substring cannot match every compressed form.
- The burst notice counts at most 100 addresses (the state cap); a flood past that reads "100 addresses". The cap is the documented one.
- A line written in the instant between the drain's rename and its read can be lost (the writer opened the file before the rename and locked it after the read). Tiny window; a lost line costs one e-mail, the ban is in the log.
