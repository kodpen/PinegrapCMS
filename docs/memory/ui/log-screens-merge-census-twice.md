---
name: log-screens-merge-census-twice
description: Census MC2, the comparison: what the Site Log, Performance Log, Firewall Log, Sends and Flow runs build twice, what differs for a recorded reason, what differs with no reason found
---

## What is the same and built twice?
- **The period list** "Last 24 hours / 7 / 30 days", default 7, rolling: `$range_options` in `view_performance_log.php`, `pg_waf_log_list_ranges()`, `pg_messages_sends_periods()` (adds 90).
- **Checked filters and their address**: `pg_waf_log_list_filters()` + `pg_waf_log_list_url()` and `pg_messages_sends_filters()` + `pg_messages_sends_url()` have one shape: a value outside the choices is the default, a default is left out of the address. The Performance Log checks inline and writes every value.
- **The search term's cut** to 200 characters: `pg_log_search_term()` (`includes/fn/forms.php`, Performance Log) and by hand in `pg_waf_log_list_filters()`, which also repairs bytes that are not UTF-8; the first does not.
- **The search box**: Site Log, Firewall Log and the Audit trail write by hand the markup `pg_list_table_search_box()` returns; so do seven more lists.
- **Figure cards**, four ways: `card h-100` with `h4` (Performance), with `h3` (Firewall), `pg_messages_sends_figures_html()` (Sends), and `pg_report_figures_html()` (`includes/fn/report_view.php`), whose cards the Sends copy repeats.
- **Clear the whole log**: a handler each in `view_log.php`, `view_performance_log.php`, `view_waf_log.php`, `view_not_found_log.php`.
- **The missing-table warning**: Performance Log, Firewall Log and 404 Log each write one.
- **A run's row**: `runsSide()` and `countsSide()` draw one each; load, more and retry are shared (`workspace/workspace-flows-run-lists.md`).

## What differs for a reason?
- The Performance Log's page tables are one grouped read, the best 25 of each kept while it streams (`pg_perf_report()`): three sorted reads hit a server's 60 s limit ([[performance-log-screen]]). They are a report, not a list of lines.
- The Firewall Log's filters stay in the address: they drive the figures, and the ban mail links to them ([[waf-log-paging]]).
- The Site Log's presets are calendar days, so a clock change does not add a day ([[list-period-order]]). Why it counts days and the others hours: not found.
- The Site Log's type buttons filter in the browser over merged files ([[site-log-merged-batches]]).
- Sends' rights follow campaigns, a flow run's follow its channel: the rows are somebody's, a log's are the site's.
- Sends has no clear: its rows are waiting mail, not history (read from its buttons; no written reason found).

## What differs with no reason found?
- **The period control**: a segmented control with six selects (Site Log), a select that submits on change (Performance), a select with a Filter button (Firewall), `pg_filter_select()` (Sends).
- **Two searches on the Firewall Log**: the address box also narrows the figures, the list's box only the rows; both use `pg_waf_log_list_search_spec()`. Why the second is there: not found.
- **How a search reads**: one phrase (Performance), every word (the driver's).
- **Who may clear**: Performance follows `pg_log_clear_allowed()` (administrators, others with mass deletion on; `workflow/decisions-made-product-21.md`). The Firewall and 404 logs: anybody who opens them. Delete All Site Logs: only with mass deletion on, administrators included.
- **How clearing is asked**: `pgConfirm` (Site Log, 404 Log), an own `<dialog>` (Performance), the browser's `confirm()` (Firewall).
- **A failed read**: an error page (Site Log, Sends), a notice and dashes (Performance), a line in the card for the list and zeros for the figures (Firewall).
- **Sort menu** in the toolbar on the Site and Firewall logs, not on Sends; headings sort on all three.
