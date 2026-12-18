---
name: data-view-widget-hunt
description: The bug hunt of the Data widget on a site page (2026-12-18): a chart whose label or value column was deleted, and what read clean
module: data_view
---

## What did the hunt fix?
- A chart whose label column was deleted from its table (or closed to the site) drew bars with no names; one whose only value column was gone drew a series of zeros, both to every visitor. Cause: `pg_data_view_rows()` only refused when no shown column at all was open.
- Now a chart needs its label column open and, unless Group is Count, one open value column; a value column that is gone is left out of the series. Otherwise the visitor sees nothing and staff the muted line: a deleted column "This Data view cannot be read: choose its table and columns again." (state `description`), a closed one the Site access line (state `closed`).
- A table view whose shown columns were all deleted now takes the same `description` line, not the Site access one.
- Test: `test_data_view_a_chart_whose_label_or_value_column_is_gone` in `tests/data_view_test.php`.

## What read clean?
- Who views (`pg_data_view_widget_viewer()`), the page cache marking (a members or named table read signed in is personal; signed out prints nothing and stays cacheable), a binned or missing table, Data off.
- An empty table ("No rows to show."), one row, all-zero and negative values in bar, line and area charts: no NaN in the SVG.
- Escaping of cells, column names, caption and title (`h()` in the table, the SVG's text marks escaped).
- Dates and figures in the table by the page language; money by its column's decimals; negative figures.

## What was left?
- A chart whose label column is a date writes its labels as stored (`2026-12-01`), on a Turkish page too: the series is built in the shared data layer (`pg_image_draw_data_series()`), whose label sort compares that text, so formatting it there needs the data layer's own change.
- A donut whose values are all zero or negative is drawn by the data layer as it is (`0 %` slices); outside this widget's code.

Related: docs/memory/designer/data-view-widget.md, docs/memory/workspace/data-view.md
