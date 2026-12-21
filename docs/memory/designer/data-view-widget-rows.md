---
name: data-view-widget-rows
description: The Data widget's designed rows (show 'rows'): the layout's main loop printed once per visible row, the column tokens and flags, sort by a column, who gets nothing
module: data_view, widgets_data_view
---

## What does show 'rows' do on the site?
- The widget's own layout is the view: its main loop (`loop_area` without a source, `_split_widget_tree()`) prints once per visible row, in the view's order, after the filter and the row limit (100 at most); everything outside the loop prints once. `pg_data_view_widget_rows_view()` in `includes/fn/widgets_data_view.php`.
- No `data_view` place part is filled and no `.table` is written: `pg_data_view_html()` prints nothing for it. A stored `show: 'table'` or chart draws byte for byte as before.
- A layout with no main loop (a chart's place part, a ready table's, none) draws the designed table starter from the view's columns: the chosen ones in order, else the open ones, twelve at most (`pg_data_view_rows_starter_columns()`).
- The starter, "Show as", "Design the rows" and the gallery starters: `data-view-widget-rows-editor.md`. Built by #17255 (site), #17280 (starter), #17297 (binding list), #17319 (canvas) and #17336 (gallery starters). The binding list: `data-view-widget-binding-list.md`; the canvas rows: `data-view-widget-canvas-rows.md`.

## Which tokens and flags are there?
- In a row: `__data_col_<column id>`, the cell as the finished table writes it (`pg_data_view_row_tokens()`, `pg_data_view_cell_text()` in the description's format, which the page's language sets).
- Printed once (also readable in a row): `__data_title` (the title, else the table's name), `__data_more_rows` ("%d more rows", empty when none was left out), `__data_head_<column id>` (the column's name). `pg_data_view_static_tokens()`.
- Flags (`eo_visible_if`): `has_data_rows`, `no_data_rows`; listed in the designer's "Show only when" for `data_view`.
- Values escaped once (`pg_data_view_widget_escape()`: `h()`, a caret as `&#94;`, so a cell holding a token is never filled). Placement ids per row (`pg_sw_uniquify_loop_row_ids()`), position tokens as every main loop; no edit pencil on a row.

## Which columns does it read?
- Every column open to the site (`pg_data_view_open_ids()`), whatever `columns` holds: a part reads the one it is bound to. A closed column has no token, so a part bound to it reads empty, and its name never reaches the page.

## How is it sorted?
- `pg_data_view_check()` takes `sort` as none, label, value or a column id (digits) for rows, with `dir` asc | desc (else `data_sort`). No label and no columns are needed (label then reads '').
- Sorted in `pg_data_view_rows()` by that column when it is open; a closed or gone column leaves the rows as the table stands. A table keeps only none, label and value.

## Who gets nothing?
- Built from `pg_data_view_read()` / `pg_data_view_rows()` only: a refused visitor, a closed table or a broken description get no layout at all; staff get the staff line alone (`pg_data_view_staff_line()`). The canvas for the person designing adds "On the site: …" after the layout. The page cache rule is the widget's (`data-view-widget.md`).
- JSON (`json: 1`) prints after the layout as for a table (`data-view-widget-json.md`), every open column.

## Where is it tested?
- `tests/data_view_rows_test.php`: the check, the sort, one row per row, a closed column's token and name, a refused reader, escaping once, 100 rows and the limit, both languages, the tokens, a finished table unchanged (an md5 of its output).

Related: docs/memory/designer/data-view-widget-rows-editor.md, docs/memory/designer/data-view-widget.md, docs/memory/workspace/data-view.md, docs/memory/designer/widget-loop-position.md
