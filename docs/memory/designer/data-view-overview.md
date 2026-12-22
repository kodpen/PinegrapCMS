---
name: data-view-overview
description: Start file of the Data widget (kind data_view) cluster: what it is, what binds it, its parts by their labels, which file holds what
module: widgets_data_view, data_view
---

## What is the Data widget?
- A system widget (kind `data_view`) that shows a Workspace Data table on a page: "As a chart", "As designed rows" (the layout's main loop printed once per row), a stored "As a ready table", or "Only JSON". Rows come from `pg_data_view_rows()` only, so Site access holds: closed columns never leave the server, a refused reader gets nothing.

## What binds it?
- Owner (2026-12-19, agent channel message 3985): rows are designed on the canvas like a collection's card, no placeholder; every widget is designable. A stored ready table or chart draws byte for byte as before until the person chooses "Design the rows" or, for a chart, "Convert to design elements": running sites keep drawing, and an automatic rewrite could drop parts the person placed around it.
- The canvas reads for the person designing (#16077), never as a visitor.

## Which file holds what?
- Registration, the bound part, staff line, page cache: `data-view-widget.md`.
- The panel ("Data Settings", the tables offered, each write held to open columns): `data-view-widget-panel.md`.
- The chart as design elements (heading, legend list, drawing, empty words): `data-view-chart-open.md`.
- Designed rows on the site (tokens, flags, sort, who gets nothing): `data-view-widget-rows.md`.
- The designed table starter, "Show as", "Design the rows", undo, the gallery's "Data cards" and "Data list": `data-view-widget-rows-editor.md`.
- Bind Data's column groups, "Columns", "Add to the row", the amber band: `data-view-widget-binding-list.md`.
- The canvas (chart and table, "On the site: …", asked again): `data-view-widget-canvas.md`; designed rows' card and copies on the canvas: `data-view-widget-canvas-rows.md`.
- Colours and number and date form: `data-view-widget-look.md`. JSON output: `data-view-widget-json.md`. The bug hunt: `data-view-widget-hunt.md`.

## How is a new part added?
- PHP and JS twins together, a default layout in its three places (`system-widget-change-checklist.md`), a new description key checked by `pg_data_view_check()`, a new token with its canvas sample.

Related: docs/memory/workspace/data-view.md, docs/memory/designer/widget-starters.md
