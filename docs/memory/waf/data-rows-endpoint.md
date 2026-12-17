---
name: data-rows-endpoint
description: data_rows.php and the firewall: no rule of its own in waf.php, its limits by address counted in data_site.php, the log rule and offence, the dts scope kept 24 h, no address stored
module: data_site
---

## Does waf.php hold a rule for data_rows.php?
- No. To the firewall it is an ordinary request: bans, country rules, the bot policy and the in-flight cap hold as for any URL. Its limits are its own, counted in `includes/fn/data_site.php` (#15956).

## How are its limits counted?
- `pg_data_rows_throttled($kind)` with `pg_data_rows_limits()`: `start`, `read` (list, mine) and `write` (add, update, delete); the numbers are owned by `workspace/data-site-rows.md`.
- `waf_rate_exceeded(waf_ip_subject($ip), 'data_rows_<kind>', …)`, only where `waf_ip_is_counted()` holds. Over the limit: 429 `rate` with `Retry-After`, a `waf_log_event()` line `rate-data-rows-<kind>` (`block`, or `would-block` in monitor mode; the 429 is sent in both), a DENY line in the text log and a burst offence of weight 5 (`waf_register_offence($ip, 5, $blocking, true)`, `waf-ban-ladder.md`).
- Counted after the cross-site check, the size and the JSON body, before the table is read. An add sent again under a known key is answered before it and counts on no limit (`workspace/data-site-add-key.md`).

## What does it keep?
- No address is stored with a row or a table: the counters are the firewall's own rate rows.
- `dts` (`PG_DATA_ROWS_SPENT_SCOPE`): an add that sets an `elapsed` value spends its token by `waf_rate_record('data_token:' . token, 'dts', 86400)`; `dts` is in `waf_rate_long_scopes()`, kept 24 h (#15977, `workspace/data-site-writes.md`).

## What else guards an add?
- The rules' `captcha` (turned on by the Site access tab or the API, `workspace/data-site-captcha.md`, #16078) asks a visitor not signed in, on an add only, for the form captcha's provider (`form-captcha-providers.md`); members and staff are not asked. `start` tells such a visitor `captcha: {provider, site_key, script}` (`pg_data_rows_captcha_out()`), and `pg_data.js` draws the widget (`workspace/data-site-script.md`).
- `pg_data_rows_captcha_passes()` sends the body's `captcha` (the widget's answer) to siteverify; refused 422 `captcha`. It runs after an add's key is looked up, so a resend of a written add is not asked again.
- Tests: `tests/data_rows_test.php` (the limits), `tests/data_rows_write_test.php` (the spent token, the captcha on start and add).

Related: docs/memory/workspace/data-site-rows.md, docs/memory/waf/waf-counter-subjects-and-endpoints.md
