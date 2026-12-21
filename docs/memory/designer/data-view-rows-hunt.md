---
name: data-view-rows-hunt
description: The Data widget designed rows bug hunt (2026-12-21): the starter refill on a later day, the gallery starters' refill, "Add to the row" in a card, what read clean
module: widgets_data_view
---

## What did the hunt fix?
- A designed table starter saved on one day never followed the table chosen on a later day: its date sample is the day it was written (`_sdDataViewSampleText()`), so `_sdDataViewRowsSig()` saw a changed row. A new widget's sample row then printed on the site for every row. Now any `Y-m-d` text reads alike in the check.
- A Data cards or Data list starter chosen before a table kept its three sample parts bound to nothing: the site printed "Sample text", "1,250.00" and a date in every card. Now `follow` also runs `_sdDataViewColumnsFill()`: the block whose children are just the parts written for the old columns (words, name, binding as written; no children, no attributes; never a `tr`) gets one part per new column, the first with the lead part's tag and classes, the rest with the second's.
- There a changed class carries over; a changed word or binding keeps the parts.
- "Add to the row" on a Data cards row appended the part to the column around the card, drawn under the card. Now it goes beside the row's last part bound to `__data_col_<id>`, with its tag (h1-h6, p, div, span, strong, small, em; else p) and classes; without one, into the innermost block that wraps only one more block.
- Tests in `tests/data_view_rows_test.php`: `test_data_view_rows_refill_a_starter_written_another_day`, `test_data_view_rows_refill_a_gallery_starter`, `test_data_view_rows_add_part_beside_the_columns`.

## What read clean?
- The site rows (`pg_data_view_widget_rows_view()`): no table or Data off print nothing for a visitor; refused, closed and broken views no layout; tokens escaped once; closed columns no token; ids per row and per placement.
- `pg_data_view_check()` for rows (sort by a column id, no label); the sort by a closed column; the row limit and "%d more rows".
- The JSON output: one script element, money in minor units, a closed column never in it, nothing on a refused read.
- "Show as" switching (layout replaced only when it cannot draw the choice, one undo step).

## What was left?
- The server fallback's columns (`pg_data_view_rows_starter_columns()`) come in the Site access rules' order, the editor's in the table's order; only a layout without a main loop draws it.

Related: docs/memory/designer/data-view-widget-rows-editor.md, docs/memory/designer/data-view-widget-binding-list.md, docs/memory/designer/data-view-widget-rows.md
