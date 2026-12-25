---
name: waf-log-paging
description: The firewall log's events (view_waf_log.php) on the list table driver, sorted and searched on the server; period, category and search filters stay in the address and drive the summary
module: waf_log_list
---

## What changed, and why?
- The screen printed the newest 500 `waf_log` rows of the period on every visit (697 KB of HTML on the dev site, issue #2054); older rows of the period could not be reached. Since TD6 (#6386) the Recent Events card is on the list table driver: `pg_waf_log_list_source()` (gate role <= 2 and the `waf_log` table) prints the first 100 rows, the next come from `list_table_rows`, every row of the period reachable; `waf_log_list_rows` is gone.
- Filters, condition, sort, search and row live in `includes/fn/waf_log_list.php` (`tests/waf_log_list_test.php`). The summary cards use the same bound condition (`pg_waf_log_list_condition()`).

## What stays as it was?
- The period selector (24 hours, 7, 30 days; default 7), the category select (every category written, ActivityPub Inbox and System too) and the search field (address, URL, rule, reference, user agent; valid UTF-8, 200 characters) stay in the address (`pg_waf_ban_log_url()` and the ban notice mail link to `?range=…&search=…`). The source's `params_out` nests them as `{"filters": {...}}` (the driver posts its own `search`); the action checks them again with `pg_waf_log_list_filters()`.
- The summary still counts requests with `SUM(hit_count)`; the list counts rows. Possible False Positives, Active Automatic Bans and the policy reports are untouched. A read that failed: docs/memory/ui/waf-log-unread.md. An empty period still shows "No firewall events were recorded in this period." instead of a table.

## How is it sorted and searched?
- Heading clicks and the sort menu (`pg_list_state('view_waf_log')`, column keys = sort codes, `pg_waf_log_list_columns()`): time (the last hit, newest first by default), hits, action, IP, rule, score; ties by `id`, newest first (the driver's `id_order`; `pg_waf_log_list_sort()['order_by']` follows the first level but the driver does not read it). The sort menu sits in the card, outside every form.
- The one search box, the address's (`log-screens-one-search.md`; `pg_waf_log_list_search_spec()`): every word in the address, method, URL, user agent, rule, reference, target or matched text, or the shown action name; a `!word` in none of them.

## Where do Release, Allow, Clear Log and Clear Reports land?
- On the view they were sent from. `pg_waf_log_list_url($filters)` gives `view_waf_log.php` plus only the non-default filters (period other than 7, a category, a search); the four forms post to it and each handler redirects to it, so the filters come back through `$_GET`. The filters are read above the handlers for this.
- Symptom fixed: opening the log for one address (ban mail, Active Automatic Bans link) and pressing Release or Allow landed on the default 7-day, unsearched view. Pinned by `test_waf_log_list_url`.

## Why do Request and Match sit in an inner `<div>`?
- A `td`'s `max-width` does not narrow an auto-layout column (and `table.chart` cells did not wrap at all): a long URL and user agent stretched the table to 2263 px and pushed Match off the card (#4340). Each cell now holds a `div.text-break` with `white-space:normal` and `min-width`/`max-width` (Request 10–22rem, Match 8–16rem), so the text wraps and the table fits its card. Do not move the limit back onto the cell.
