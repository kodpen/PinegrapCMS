---
name: report-table-rows
description: Order, visitor and shipping report tables: group names and Grand Total as row headers, detail rows and product names as links, percent figures through '{var:1}%' (Search Console too), named yes marks
---

## How are the report percentages printed?
- Every percent cell of the order and visitor reports (the Grand Total's 100 included) and Search Console's `search_console_percent()` print `h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($x, 2))))`: Turkish gives `%45,23`, English `45.23%`. Before, `pg_format_number($x, 2) . '%'` showed `45,23%` on a Turkish panel, unlike the dashboard and ERP (`dashboard-keyboard.md`).
- Search Console's change badge keeps the `+` / `-` outside the template and passes `abs()` (`+%12`), as `widget_31.php` does.
- The ` %` column headers stay as they are.

## How do the detail rows open an order, a visitor or a product?
- With Show Detail on, the order number and the visitor id are `<a href>` links: `view_order.php?id=N&send_to=` + `urlencode()` of the report URL, and `view_visitor.php?id=N&visitor_report_id=…`. The href is built raw and printed with `h()`, not from an `escape_javascript()` string.
- The rows were `<tr class="pointer" onclick="window.location.href=…">` before, so no keyboard or screen reader could open an order or a visit from a report. The shipping report's product name cell had the same mouse-only onclick; it holds a link to `edit_product.php?id=N` now.

## How are the visitor detail marks drawn?
- Form submitted, Order created, Retrieved, Checked out and Completed print `$output_yes_mark`: a `task_alt` icon with `role="img"` and `aria-label` Yes (`list-and-table-screens.md`), not a bare `*` read as "star".

## How do the report rows name their figures?
- The order and visitor reports' corner cell (above the group-name column) is `<th colspan=N>` with the chosen summarize-by labels joined by ` / ` (`Year / Month / Product`), read back with `array_search(..., $summarize_by_options, true)`; with no summarize-by it is an empty `<td>`. Each level's group name and the Grand Total label are `<th scope="row">` with the same colspan and classes; the indent spacer cells and the detail rows stay `td`.
- The name cells carry no `text-nowrap`: `.pg-report-table` keeps them on one line and lets them wrap on a phone, where the class made a long name run over the figures.
- The shipping report's product cell is `<th scope="row" class="chart_label fw-normal">` (a `th` is bold by default, the row is not) and its tfoot Grand Total is `<th scope="row">`. DataTables reads body `th` cells like `td`.
- Before, the corner was an empty `&nbsp;` heading and every name a `td`: a screen reader heard "Total 1.234,00 TL" without the month or product it belonged to.

## How are the levels told apart?
- By row classes, since #8981: `pg-report-l1`, `pg-report-l2`, `pg-report-l3`, `pg-report-detail`, `pg-report-total` on `table.pg-report-table` (`look-report-screens.md`). The inline row colours (`#969696` and the rest) and the inline bold are gone.

Tests: `tests/report_tables_links_test.php`, `tests/report_screens_bs6_test.php`.

Related: docs/memory/ui/report-screen-controls.md, docs/memory/ui/dashboard-keyboard.md, docs/memory/ui/order-report-totals.md
