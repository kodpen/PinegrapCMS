---
name: data-view-widget-canvas
description: The Data widget on the canvas: drawn for the person designing when they read the table, the line saying who sees it on the site, the sample, when the answer is asked again
module: widgets_data_view
---

## What does the canvas draw?
- A chart opened as elements: its parts, the drawing and the legend filled from the same answer (`data-view-chart-open.md`). The box below is for a chart kept as one picture, a ready table and Only JSON.
- Designed rows whose layout holds a main loop get no box: the layout is the view, the card and its copies filled with the rows read (`data-view-widget-canvas-rows.md`). A part reading a closed column fades and the loop band turns amber (`data-view-widget-binding-list.md`).
- `_sdAppendDataView()` after the ghost records: inside the bound part, an inert `sd-ghost` box holding what `designer/preview_widgets` returns with `canvas: true` for the widget's settings and an empty layout (so only the view comes back), fetched 400 ms after the settings change and cached per widget by its settings.
- With no table, or until the answer arrives, a sample bar chart with "Sample chart: the chosen Data table is drawn here as the site shows it." Never in the tree JSON.
- Only JSON: the answer's script element is dropped, so the canvas shows the staff line "This Data view is added to the page as JSON only." and who sees it; before the answer a box "Only JSON: the rows are added to the page's source for tools to read; nothing is drawn here." Owner (2026-12-19): `data-view-widget-json.md`.

## Who is the canvas's view read for?
- The handler sets `pg_data_view_widget_designer($user)` for a `canvas` request (and ignores `preview_as`), cleared after. The renderer then draws for that person when the table is one they read (`pg_data_view_widget_read_tables()`, the panel list's rule), whatever its View level above Nobody: `pg_data_view_rows(…, $designing)` skips the level check, never the open columns (#16077).
- Under it one muted line: "On the site: everyone" / "On the site: every signed-in member" / "On the site: the people named under Site access" (`pg_data_view_audience_line()`; a chart's in its figcaption).
- A table the person does not read, a closed table and a table with no open column keep the staff line. The Preview and a live visit never take this path.
- Why it discloses nothing: the person already reads every row and column of the table in the Workspace; closed columns still never leave the server. Before #16077 the canvas read as nobody, so a members or named table showed only the staff line and columns, filter and colours were chosen blind.

## When is the answer asked again?
- When the panel's table list is asked again (its 30 s rule, `_sdDataViewTablesGet()`) and when the studio's window gets the focus back (`_sdDataViewStale()`); the canvas is redrawn only when the answer changed. Before, a Site access saved in another tab or a new row showed only after a setting changed or a reload.

## Where is it tested?
- `tests/data_view_test.php` (each level drawn designing, the line, a refused reader, closed columns), `tests/data_view_widget_test.php` (the read rule, the handler, the script hooks).

Related: docs/memory/designer/data-view-widget.md, docs/memory/designer/data-view-widget-panel.md, docs/memory/designer/preview-as-bar.md
