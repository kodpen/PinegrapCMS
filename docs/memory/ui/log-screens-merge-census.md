---
name: log-screens-merge-census
description: Census MC2, the sides: Site Log, Performance Log, Firewall Log, Sends (the mail queue), Automatic sends, Flow runs: who opens each, filter, period, sort, export, row buttons, failed states
---

## How to read it?
- Counted 2026-12-22 in code, the first two as PR #17600 leaves them. Built twice: [[log-screens-merge-census-twice]]; proposal: [[log-screens-merge-census-proposal]].
- "Driver" is the list table driver (`includes/fn/list_table.php`): batches, heading sort, Columns, Details, Excel export.

## Site Log (`view_log.php`, `includes/fn/site_log_list.php`)?
- Entered from System tools › Monitoring and the dashboard; role 0-2 (`validate_area_access()`, `'manager'`). Error log files: role 0 only.
- Period: calendar days, Today / Last 7 Days / Last 30 Days / View All, and an Advanced Filters bar of six selects; default 30 days.
- "Show Error Logs" (kept in the session) merges the error files in and adds type buttons (`pg_list_seg_filters()`). Search: the driver's.
- Driver list, sort menu, export. Rows: Show More, Copy. Below: Panel JavaScript Errors (50 rows, role 0).
- Empty: the driver's line. Failed: `output_error()`, an error page.

## Performance Log (`view_performance_log.php`, `pg_perf_report_read()` in `includes/fn/seo.php`)?
- Entered from System tools while monitoring is on, and the dashboard; role 0-2.
- Period: rolling 24 hours / 7 (default) / 30 days, and an area; both selects submit on change. Search: one phrase, in the address.
- Four figure cards, then three plain tables: the 25 slowest pages, the 25 heaviest, the 50 slowest requests. The first two sort by own headings (`pmon_sort_header()`); no paging, export or row buttons.
- States: monitoring off, tables missing, empty period, a read that did not finish (notice and dashes; its notice stands always, #17653).

## Firewall Log (`view_waf_log.php`, `includes/fn/waf_log_list.php`)?
- Entered from Site Settings › Firewall, the dashboard and the ban mail (`waf_notice.php`, with `range` and `search`); role 0-2.
- Period: the same three rolling choices, a category, a search, sent with a Filter button. A second search box, the driver's, over Recent Events.
- Four figure cards; Recent Events on the driver with sort menu and export, no row buttons. Side tables: Possible False Positives (Allow), Active Automatic Bans (Release), Content Security Policy Reports.
- States: table missing, empty period, "No events match the filter." with Clear the filter, "Query failed." in the card. A failed summary reads as empty (#17654).

## Sends (`messages_sends.php`, `includes/fn/messages_sends.php`)?
- Communication › Sends; `mail_queue.php` only leads there. `validate_email_access()`: role 0-2, and role 3 with the Campaign Manager right, who sees their own campaigns only.
- Period: rolling, the same three and 90 days; channel as a segmented control, source and state as `pg_filter_select()`. Search: the driver's.
- Up to five figure tiles that count states, not the filter. Driver list, heading sort, export. Rows: Retry, Delete, a campaign folds open to its recipients. Run now for role 0-2. A calendar view.
- Empty: the driver's line. Failed: `output_error()`.

## Automatic sends (`messages_automatic.php`, `includes/fn/messages_automatic.php`)?
- Communication › Automatic sends (gate `email_or_flows`). It lists flows that send, not what was sent: start, sends, status, runs today, changed. Printed whole on the driver; no period or filter.

## Flow runs (`runsSide()`, `loadRuns()` in `assets/js/workspace_flow.js`; `ws_flow_runs_list()` in `includes/workspace/flow_runs.php`)?
- "Flow runs" on a flow's canvas: a side panel, one flow, newest first, 20 a page with a button for more. For whoever may view the flow; its owner reads all runs, others those of channels they read.
- No period, search, sort or export. A count on a box narrows it to that box and state (`countsSide()`, 7 days for passed and failed).
- A run opens on the canvas. Empty: a sentence. Failed: the reason with Try again.
- Runs of all flows (`ws_flow_runs_across()`): only the API and a digest, no screen.
