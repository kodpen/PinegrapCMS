---
name: bug-hunt-areas-visitor-report
description: Visitor report screen hunt (#13966): what was read, the four faults fixed (detail page, empty shares, Currency with commerce off, export links), what was left
module: visitor_report
---

## What was read?
- `view_visitor_report.php` whole: the saved report and ready report load, the summarize-by and filter options, the period presets and the session range, the daily summary merge, the grouped totals, the CSV export, the detail rows and their pager, the Grand Total row, the save and delete branch.
- Helpers it calls: `includes/fn/visitor_report.php`, `pg_visitor_summary_report_rows()`, `prepare_amount()`, `pg_report_view_visitor_figures()`.

## What was fixed (PR #13966)?
- A detail page past the last one (`detail_page=99`, a pager link kept after the range shrank) listed nothing under "Showing 49,001 to 600 of 600". `pg_visitor_report_detail_page()` clamps the page to 1 through the last after the count, before the page is read.
- An empty report's Grand Total row read 100.00% for Visitors %, Page Views % and Order Total % beside zero totals. The three shares go through `pg_visitor_report_share()`: 0% over nothing.
- With commerce off a kept multi-currency setting still offered a Currency level and a Currency filter. Both now ask for `ECOMMERCE` too, as Visit Details does. A saved report with a Currency level or filter still opens: the column and the filter SQL are kept.
- Export All to CSV and Export to Excel stood only in the detail pager, so a report with detail off or with 500 visits or fewer could not be exported. The bar stands under every report with a visit; the count and the pager only when the listing has more than one page. The CSV link is `pg-button pg-button-ghost pg-button-sm`, as the Excel link beside it (it was `btn btn-outline`).
- Tests: `tests/visitor_report_hunt_test.php`; `tests/phone_width_strips_2_test.php` follows the CSV link's class.

## What was left, and why?
- A Date filter that reaches back past the raw visit rows: the older days are left out with no notice, since the notice is only written for the date changer's window. Saying when a filter reaches them needs a reading of each operator; not a hunt's fix.
- Detail rows come 500 a page in the query's group order, while the groups are drawn in their Order by order: page one can fill groups lower on the screen. A change of how the listing pages.
- A level 2 or 3 chosen under a -None- level 1 is ignored silently; the form takes it.
- The `BASE_CURRENCY_SYMBOL` fallback at the top of the file is dead (`init.php` always defines it): clean-up, not a fault.
- The CSV export lists raw visits only, so days kept only in the daily summary are not in it (the screen's notice says those visits are no longer listed).

Related: docs/memory/visitors/visitor-report-filters-and-form.md, docs/memory/visitors/visitor-report-sql-pitfalls.md, docs/memory/workflow/bug-hunt.md
