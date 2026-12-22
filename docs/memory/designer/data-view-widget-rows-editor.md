---
name: data-view-widget-rows-editor
description: The Data widget's designed rows in the editor: the designed table starter in its three places, the sample columns and their refill, "Show as" and "Design the rows", undo
module: widgets_data_view
---

## What does the designed table starter hold?
- `div.table-responsive > table.table.table-sm.align-middle`: `caption.caption-top` bound `__data_title`, `thead > tr > th[scope=col]` bound `__data_head_<id>`, `tbody > loop_area > tr > td` bound `__data_col_<id>` (number, money, formula `text-end`), then `p` "No rows to show." (`no_data_rows`) and `p.pg-hide-if-empty` bound `__data_more_rows`: the ready table's look.
- Three places: `pg_data_view_rows_default_tree()` (PHP), `_sdDataViewRowsTree()` (`_buildStarterTree('data_view')`), the server fallback above; `tests/data_view_rows_test.php` compares PHP and JS node for node under Node.
- No table chosen: three sample columns "Name", "Amount", "Date" bound to nothing. Choosing a table (and another one later) writes the head row and loop row again from its columns only while they are as the starter wrote them (the part's `_sdDataViewRowsFill()`); a row the person changed is kept.
- Any `Y-m-d` sample reads alike in that check (`data-view-rows-hunt.md`).

## How does a widget get designed rows?
- A new widget starts with `show: 'rows'` and the starter (`_swTypeDefaults()`).
- Where the code is: the starter (`_sdDataViewRowsTree()`, `_sdDataViewPlaceTree()`) and the undo step (`_sdDataViewTreeStep()`) in the core, built at once; the switch and the refill in the part `dataviewrows` (`style_designer_dataviewrows.js`, `designer-parts-on-demand.md`), loaded on the first change.
- "Show as": "As a chart", "As designed rows", "As a ready table" (only while a stored `show: 'table'`), "Only JSON", two a line (`.sd-dv-shows`). The part's `switchShow`: rows on a layout without a main loop writes the starter from the chosen columns; chart on a layout without the place part writes its elements (`data-view-chart-open.md`), a ready table the place part alone; Only JSON keeps the layout. One undo step brings layout and choice back (the step's `cfgStep`).
- The panel's fit keeps `show: 'rows'` (no column added; `sort` may be an open column's id). Designed rows' "Columns" is a binding list: `data-view-widget-binding-list.md`.
- A ready table shows "This table is drawn as it is. Design its rows to change their look." and "Design the rows" (the same switch to rows). Nothing changes a stored table until the person chooses.
- The loop is the widget's one main loop: delete and copy protection and the one-loop drop rule hold as for every system widget (`_isDeleteProtected()`).

## Which gallery starters has the Data widget?
- Layout Template › Starters: "Data cards" (a card per row, three to a line from `lg`) and "Data list" (a `list-group` item per row), whole layouts in `pg_sw_starters('data_view')`: the title (`h2.h5` bound `__data_title`), the row in its own loop, "No rows to show." and "%d more rows" as the table starter.
- The row's marked element (`props.starterColumns`: `lead` and `rest`, a tag and classes) gets one part per column from `_sdLgDataColumnNodes()`: the widget's chosen columns, else the open ones, twelve at most (`_sdDataViewStarterColumns()`, in the core since #17336), the first as `lead`; no table chosen gives the three sample columns, bound to nothing.
- Choosing a table later writes those parts again from its columns while their words and bindings are as written (`_sdDataViewColumnsFill()`, `data-view-rows-hunt.md`).

## Where is it tested?
- `tests/widget_starters_test.php`: the two starters' shape and bindings; `tests/data_view_rows_test.php`: the column parts under Node, and the PHP tree, the editor's twin node for node under Node, the fallback for a layout without a loop, the fit keeping rows, the refill of an unchanged row only, the loop's delete protection.

Related: docs/memory/designer/data-view-widget-rows.md, docs/memory/designer/data-view-widget-panel.md, docs/memory/designer/system-widget-change-checklist.md
