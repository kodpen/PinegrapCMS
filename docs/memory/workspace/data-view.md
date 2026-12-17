---
name: data-view
description: A Data table shown on a site page (#15961): the description's check with columns and where, the site reader and the columns it hands out, the SVG chart, the HTML table, the staff line
module: data_view
---

## Where is it?
- `includes/fn/data_view.php`, not in the `functions.php` manifest: the widget's renderer (`designer/data-view-widget.md`) loads it with `require_once`; it loads `image_draw_data.php` and, when it reads, the Workspace module's functions (`includes/workspace/bootstrap.php`). No URL-called file: the view is drawn while the page is, so there is no new public endpoint and no `waf/` rule.
- No chart library, no picture file, no Imagick. Site access it obeys: `data-site-access.md`.

## What does the description hold?
- `pg_data_view_check($cfg)`: the data layer's description (`ui/image-editor-data-layer.md`, `pg_image_draw_data_check()`) and `columns` (column ids in order, 12 at most, digits only) and `where` (`ws_wtable_where_list()`, 3 conditions at most, each with a column and a known comparison; all must hold). Codes: the layer's, `data_view_columns`, `data_view_where`, `data_limit`.
- A table view without a label takes its first column. `limit`: a chart 0-50 labels, a table 0-100 rows (0: the kind's cap, 100 rows for a table).
- The description is the stored widget configuration, checked on every draw.

## What does a visitor read?
- `pg_data_view_rows($table, $cfg, $user_id, $reader)`: state `gone` (no table, binned, another table's id), `description`, `closed` (view level 0, or no shown column open), `refused` (`pg_data_site_may(…, 'view', …)` says no), '' shown.
- Only the columns both the table's `site_rules.columns` open (of a kind `pg_data_site_open_kinds()` reads) and the description shows; a closed column's cells and name never leave the server. A condition on a closed column holds for no row, so nothing is learnt of it.
- It reads with a site reader (`pg_data_view_reader()`: named people, `ws_wtable_columns()`, `ws_wtable_rows()`), never `ws_canvas_data_rows()`'s team reader. Cells as `ws_canvas_data_cell()` shapes them.
- A table view is sorted here (`ws_wtable_rows_sorted()`, label or first value) and cut; a chart's rows go to `pg_image_draw_data_series()`.

## How is it drawn?
- `pg_data_view_html($cfg, $user_id, $staff)`: a chart is the layer's marks at 800 x 450 written by `pg_data_view_svg()` in a `figure.pg-data-view`; a table is `pg_data_view_table_html()`: `table table-sm` in `table-responsive`, a caption (title, else the table's name), heads, numbers at the end, "%d more rows" under it.
- `pg_data_view_svg()`: `polygon`, round-capped `polyline`, `text` with `text-anchor`; `role="img"` and a `<title>`; no font named, so the page's font. Numbers only as numbers, colours only `#rrggbb` (else none), anchor and weight from their lists, every word through `h()`.
- Table cells (`pg_data_view_cell_text()`, `pg_data_view_figure()`): a number or formula with every decimal it holds, up to six, no trailing zeros (`0.125`, `1,200.5`); money by its column's decimals (0-3, `pg_data_view_rows()` hands them as `columns[id].decimals`), a whole amount whole (`1,200.50`, `1.234` at three, `49`); a date en `Dec 1, 2026`, tr `01.12.2026`, with its time.
- Why: until the pre-beta hunt (2026-12-17) every figure went through `pg_image_draw_data_format()` (two places: `1.234` showed `1.23`). The chart keeps that layer's short figures.
- A value below zero: a column down from a visible zero line, the scale down to the minimum, lines below zero, a donut's slice left out with its figure and `–` (`canvas-data-below-zero.md`).
- Not shown: a visitor gets nothing; staff (`$staff`, the caller's call) one muted line saying why (`pg_data_view_staff_line()`).

## Where is it tested?
- `tests/data_view_test.php`: the check, each view level, closed columns never in the output, every fixture case as SVG, escaping, the table, 100 rows, the staff line.

Related: docs/memory/workspace/data-site-overview.md, docs/memory/workspace/data-site-access.md, docs/memory/designer/data-view-widget.md
