---
name: waf-block-page-wording
description: The block page names the kind of refusal (ban with its end, rate, country, content, automated client), no rule or matched text; owner-approved texts; English shield page
---

## What does the block page say?
- `waf_deny()` takes the kind from `waf_deny_kind($status, waf_last_rule(), waf_last_category())` and the title and sentence from `waf_deny_texts($kind, $end)`: `ban` (rule `ip-list`) "Access Paused" with "…blocked by the site firewall until {time}…", `rate` (429) "Too Many Requests", `country` "Not Available in Your Region", `content` (sqli, xss, lfi, rce, protocol) "Request Blocked" asking to reword, `bot` (bot, tool) "Automated Access Blocked". The Reference line stays under each.
- A `content` refusal of a POST adds `waf_deny_form_hint()`: go back in the browser, send code as a picture or a file (#21225).
- `other-429` (rule `concurrent`, the open-at-once cap) and `other` (a wrong key and the rest) keep the texts from before.
- Owner (2026-11-13, agent channel message 2060, recorded on #9125): the five texts approved as written in English and Turkish; a ban without an end drops the time; the shield page stays English-only.

## What does a program get?
- JSON with the same status, `Retry-After` and reference, from the firewall and the ban shield alike (`pg_firewall_refusal_json()` in `includes/db_guard.php`, chosen by `pg_db_guard_answer_kind()`, #22627). Before, an API client or the panel's own call failed on parsing the page.
- `integration.php`, `mcp.php`, `mcp_compact.php`: `{"error": {code, message, request_id, reference}}` with `X-Request-Id`. `api.php`, `X-Requested-With`, a JSON-only `Accept` or a plain `fetch()` (`Sec-Fetch-Dest: empty` with no `text/html` in `Accept`): `{status: "error", code, error, message, reference}`.
- `error` and `message` both hold the sentence, since screens print either; `code` names the refusal. Before (#23143) `error` was the code, and a search box showed "firewall_refused"; a plain `fetch()` got the HTML page and a screen showed "Unexpected token '<'". The busy database's JSON has the same shape.
- The code is `rate_limited` (429) or `firewall_refused` (403, in `api_error_catalogue()`). The message is the page's sentence with the reference behind it; no rule is named.

## Where does a ban's end come from?
- `waf_ban_end_for($ip, waf_ip_block_expiries($monitor))`: the latest end among the entries covering the address, 0 (no time shown) when one of them has none. Printed as `date('Y-m-d H:i T')`, the site's clock, like `pg_ban_shield_page()`.

## What about the request that earned a ban?
- `waf_register_offence()` logs `auto-ban` (category `ban`) after the refusal it counts, so `waf_last_category()` is `ban` when `waf_deny()` runs. Then `waf_deny()` names the ban when one now covers the address (lists read again), otherwise what refused it: `waf_refusal_category()`, the last category logged other than `ban` (a staff address spared a ban).

## Why is the shield page English?
- `pg_ban_shield_page()` (`includes/db_guard.php`) answers before the database and `lang()`; it carries the ban text in English, title "Access Paused".

Related: docs/memory/waf/waf-ban-shield-mirror.md, docs/memory/waf/waf-kill-switch-and-monitor-mode.md
