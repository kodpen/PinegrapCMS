---
name: data-view-widget-hunt
description: The Data widget bug hunt (2026-12-18): a chart's deleted label or value column, date labels by page language, the empty donut, the all-zero axis, what read clean
module: data_view, image_draw_data
---

## What did the hunt fix?
- A chart whose label column was deleted from its table (or closed to the site) drew bars with no names; one whose only value column was gone drew a series of zeros, both to every visitor. Cause: `pg_data_view_rows()` only refused when no shown column at all was open.
- Now a chart needs its label column open and, unless Group is Count, one open value column; a value column that is gone is left out of the series. Otherwise the visitor sees nothing and staff the muted line: a deleted column "This Data view cannot be read: choose its table and columns again." (state `description`), a closed one the Site access line (state `closed`).
- A table view whose shown columns were all deleted now takes the same `description` line, not the Site access one.
- A filter on a column deleted or of a type it no longer fits takes the `description` line, on a closed one the Site access line (#18896).
- Test: `test_data_view_a_chart_whose_label_or_value_column_is_gone` in `tests/data_view_test.php`.

## What read clean?
- Who views (`pg_data_view_widget_viewer()`), the page cache marking (a members or named table read signed in is personal; signed out prints nothing and stays cacheable), a binned or missing table, Data off.
- An empty table ("No rows to show."), one row, all-zero and negative values in bar, line and area charts: no NaN in the SVG (the all-zero axis's labels were not checked then: fixed after, below).
- Escaping of cells, column names, caption and title (`h()` in the table, the SVG's text marks escaped).
- Dates and figures in the table by the page language; money by its column's decimals; negative figures.

## What was fixed after the hunt?
- A chart whose label column is a date wrote its labels as stored (`2026-12-01`), on a Turkish page too. Now `pg_image_draw_data_series()` writes a label column of type `date` by the description's format (the page's language): tr `01.12.2026`, en `Dec 1, 2026`, with its time. It sorts on the stored text first, so the order stays by date. Writer: `pg_image_draw_data_date()` (JS twin `M.dataDate()`); the table's `pg_data_view_date()` calls it.
- Only the Data view hands the column's type (`columns[id].type`); the canvas's columns carry a name only, so its labels stay as stored, unchanged.
- A donut whose values were all zero or all below zero drew `0 %` slices round an empty ring. Now it is the empty chart (the title, then "No rows to show." muted), in both twins (`pg_image_draw_data_marks()` / `M.dataMarks()`). A donut with one slice below zero is unchanged: that slice left out with `–`, no NaN.
- A Bar, Line or Area chart whose values were all 0 drew seven gridlines all labelled `0` (issue #16523): the scale took its step from the draw's floor of `1e-9`. Now `pg_image_draw_data_scale()` / `M.dataScale()` give a maximum of at most `1e-9` with nothing below zero the axis 0 to 1 in one step (gridlines `0` and `1`), on the site's Data widget and the canvas Data layer alike (PR #16566). A single non-zero value and negative values scale as before.
- Tests: `test_image_draw_data_scale` (the 0/0 axis); fixture cases `bar_all_zero`, `line_all_zero`, `area_all_zero` in `tests/fixtures/canvas_data/layers.json`.
- Tests: `test_image_draw_data_series_writes_a_date_label_by_the_format`, `test_image_draw_data_donut_with_nothing_above_zero`, `test_image_editor_data_date_label`, `test_data_view_chart_writes_a_date_label_by_the_page_language`; fixture cases `donut_all_zero`, `donut_all_below_zero` in `tests/fixtures/canvas_data/layers.json`.

Related: docs/memory/designer/data-view-widget.md, docs/memory/workspace/data-view.md
