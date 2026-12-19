---
name: data-view-widget-json
description: The Data widget's JSON output: "Show as" › "Only JSON" and the "Also add as JSON" switch, the script element tools read, its shape, who gets it, money in minor units
module: data_view, widgets_data_view
---

## Why does the widget write JSON?
- Owner (2026-12-19): the Data widget can put its rows on the page as JSON, so tools read the rows straight from the page instead of scraping the table. "Show as" has a third choice, "Only JSON" (nothing drawn), and "As a chart" / "As a table" have the switch "Also add as JSON" with a short risk note under it.

## What does the description hold?
- `show: 'json'` for Only JSON; `json: 1` for the switch on a chart or a table (the panel stores nothing when it is off). `pg_data_view_check()` takes `json` as 0, 1, true, false, '0' or '1' (else `data_view_json`) and returns data `json` 1 or 0, always 1 for Only JSON. A description without the keys reads as before.
- Only JSON reads as a table view (`pg_data_view_rowed()`): its "Columns", label from its first column, sort, "Rows" up to 100. No column ticked: every open column, twelve at most; `_sdDataViewFit()` keeps the same rules.

## Where is it on the page?
- `<script type="application/json" class="pg-data-view-json" data-pg-data-view="<widget id>">`, written by `pg_data_view_json_html()`. A chart or a table with the switch prints it right after the figure or table. Only JSON prints it alone: the renderer draws no layout around it (`pg_data_view_widget_json_only()`), so no heading stands over an empty box.
- Encoded with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE` (plus the UTF-8 substitute where PHP has it): a cell holding `</script>` cannot end the element. Encoding that fails prints nothing.
- Only the site widget writes it: `pg_data_view_html()` writes JSON only when its options carry `json` (the widget's id), which `_render_system_widget_data_view()` alone passes.

## What is its shape?
- `{"table": 7, "name": "Regions", "title": "", "columns": [{"id": "11", "name": "Region", "type": "text"}, {"id": "17", "name": "Price", "type": "money", "decimals": 2}], "rows": [{"11": "North", "17": 1250}], "more": 0}`.
- A row is an object of cells by column id, as the site reads them (`ws_canvas_data_cell()`: a status its label, a checkbox the page's Yes or No, a date as stored); money in minor units as stored (1250 with two decimals is 12.50). `more`: rows left out by the row limit.
- A chart's JSON holds the rows it is drawn from (its label and value columns, after the filter, before grouping), 100 at most (`pg_data_view_json_data()`).

## Who gets it?
- Built from `pg_data_view_rows()` only, never a query of its own: the same Site access level, filter, row limit and open columns (`pg_data_view_open_ids()`); a closed column's name or cell never reaches the page.
- A refused visitor, a closed table or a broken description: nothing, no script element, no empty JSON. Page cache as in `data-view-widget.md`: a members or named table read signed in is personal; one open to everyone is cached with its JSON.
- Owner (2026-12-19): "This Data view is added to the page as JSON only." shows only on the Page Design Studio canvas; the site page prints the script element alone, for staff and visitors alike (#16827).
- `pg_data_view_html()` prints it when `designing` or, for staff, `canvas` (set when `pg_data_view_widget_designer()` is), so the canvas shows it even to a person who does not read the table: never an invisible box. The Preview is the page as visitors see it: no line.
- The other staff lines (no table, Data off, refused, closed) are unchanged.

## Where is it tested?
- `tests/data_view_test.php` (`test_data_view_json_*`), `tests/data_view_panel_test.php` (`test_data_view_panel_fit_json`, `test_data_view_panel_json_controls`), `tests/data_view_widget_test.php` (`test_data_view_widget_json_only`).

Related: docs/memory/designer/data-view-widget.md, docs/memory/designer/data-view-widget-panel.md, docs/memory/designer/data-view-widget-canvas.md, docs/memory/workspace/data-view.md
