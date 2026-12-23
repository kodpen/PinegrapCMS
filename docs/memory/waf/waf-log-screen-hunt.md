---
name: waf-log-screen-hunt
description: Bug hunt of the Firewall Log screen (view_waf_log.php, waf_log_list.php): what was checked, the posted-address fix, what read clean and what was left
module: waf_log_list
---

## What was fixed?
- A Release or Allow post whose address came as an array (`release_ip[]=x`, `allow_ip[]=x`) raised "Array to string conversion" on PHP 8 and Release reported "No automatic ban on Array". Both handlers now read the address with `pg_waf_log_posted_address($_POST, $key)` (one value, trimmed; an array or nothing is ''), pinned by `test_waf_log_posted_address` (2026-12, Bug hunt — WAF Log screen).

## What read clean?
- Escaping: every logged field (address, method, URL, user agent, rule, reference, target, match) goes through `h()` in `pg_waf_log_list_row()`; the stored strings are valid UTF-8 (`waf_log_text()`), so no cell prints empty and the rows' JSON never fails. Possible False Positives, Active Automatic Bans and the policy reports escape every value; `waf_csp_report_record()` keeps only strings.
- Filters: period, category and search are checked by `pg_waf_log_list_filters()` (arrays count as not given) and reach SQL only as `?` values; the false-positive lookups quote addresses with `escape()` and cast times to `int`.
- Actions: Clear Log, Clear Reports, Release and Allow are POST with `validate_token_field()`; the screen and the list driver's source both gate role <= 2 (Manager and above); Clear Log is narrower (`ui/log-screens-one-clear.md`). Allow accepts only `waf_is_ip()` addresses and releases auto bans covering it, /64 ranges included (`waf_ip_matches()` CIDR branch).
- Export to Excel writes logged text as inline strings, never formulas (`xlsx_write.php`).
- Paging: the list's total and the summary use the same bound condition (`pg_waf_log_list_condition()`).

## What was left?
- The toolbar sentence "{n} requests are stored as {m} rows" counts requests without ban rows but rows with them, so a period with bans can read more rows than requests. Left: which number to show is a wording choice, not a fault a user is blocked by.
- The ban log link searches a range by substring (`pg_waf_ban_log_search()`): 1.2.3.4 also lists 11.2.3.45, and 2001:db8::/64 lists every 2001:db8: address. Documented behaviour, kept.
