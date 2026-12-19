---
name: data-view-designed-rows
description: Plan (owner 2026-12-19): the Data widget's rows designed on the canvas like a collection's card, one row repeated per Data table row, or its rows as JSON; steps DR1-DR6
priority: 5
---

## What is it for?
- Owner (2026-12-19, agent channel message 3985): the Data widget (kind `data_view`) skipped the design freedom the other widgets have: no loop and no way to edit the table inside it. The visual designer uses no placeholders, and every widget is designable: as in a collection, the first row is designed and the rows after it are filled with the data, a table too.
- Today one part bound `_bindings.section = 'data_view'` is replaced by a finished chart or `.table` (`designer/data-view-widget.md`). The chart stays as it is.

## What does the person do?
- "Show as" gets "As designed rows". The widget's layout then holds a main loop (`loop_area` without a source), as a form list does: the person designs one row in it, a table row (`tr` inside `tbody`, `buildTableLoopAreaEl()`) or any block (card, list item), and binds its parts to the chosen table's open columns from Bind Data, as parts bind to record fields.
- The site prints that row once per visible row, in the widget's order, after the filter and the row limit. Everything outside the loop (a heading, the table's `thead`, a note) prints once.

## Which mechanism is reused?
- The main loop of the listing kinds: `_split_widget_tree()`, the position tokens (`designer/widget-loop-position.md`), placement ids (`pg_sw_uniquify_loop_row_ids()`), the finish pass, token escaping once (`pg_sw_apply_tokens()`). No second loop kind and no new node type.
- Rows come from `pg_data_view_rows()` as now (`workspace/data-view.md`), so Site access holds unchanged: closed columns never leave the server, a refused reader gets nothing (layout included, `pg_data_view_widget_place()`), staff get the staff line, the page cache rule (`pg_data_view_widget_personal()`) and the number and date form by language stay (`designer/data-view-widget-look.md`).
- The canvas draws for the person designing (`designer/data-view-widget-canvas.md`) and follows the card with real rows the way ghost records do (`designer/designer-widget-ghosts-and-edit-chips.md`).

## What happens to a saved Data widget?
- Nothing until the person chooses. A stored `show: 'table'` keeps the finished `.table` byte for byte, and a stored chart its chart; no tree or setting is rewritten on open or save.
- A stored finished table shows "As a ready table" in "Show as" only while it is stored, with a "Design the rows" button: it writes the designed starter from the widget's chosen columns, title and settings, so the first look matches, then sets `show: 'rows'`. Undo takes it back.
- Why opt-in: running sites keep drawing as now (Fixed rules 6); a rewrite could drop parts the person placed around it.

## What does a new widget start with?
- `show: 'rows'` and the designed table starter (DR3): a caption bound to the title, a `thead` row of column headings, a `tbody` loop row of cells, and an empty-state line under it. A table not yet chosen keeps the starter's three sample columns.
- "As a chart" keeps today's `data_view` place part and canvas.

## What about JSON?
- The rows can also go on the page as JSON for tools (owner 2026-12-19, message 3998): `plans/data-view-designed-rows-json.md`, step DR2.

## What holds for every step?
- No schema change: the description stays the widget's stored settings, checked by `pg_data_view_check()` on every draw (a new key gets a code).
- PHP and JS twins together; a default layout in its three places (`designer/system-widget-change-checklist.md`); site output on Bootstrap 5.3.8; texts through `lang()` / `_sdT()` and `tools/tr_add.php`.
- A step that draws a screen opens it on a sandbox and fills "Screen check".

Related: docs/memory/plans/data-view-designed-rows-steps.md, docs/memory/plans/data-view-designed-rows-screens.md, docs/memory/plans/data-view-designed-rows-json.md, docs/memory/designer/data-view-widget.md, docs/memory/designer/widget-lists.md
