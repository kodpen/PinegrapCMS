---
name: data-view-widget-panel
description: The Data widget's panel (#16003): the tables it offers (those the person reads, closed ones shown closed), its controls, how each write is held to the table's open columns
---

## Which tables does the panel offer?
- `designer/data_view_tables` (`includes/panel/designer.php`, designers only; a clean read for the page cache) answers `pg_data_view_widget_tables($user)` in `includes/fn/widgets_data_view.php`: the tables the person reads in the Workspace (`pg_data_view_widget_read_tables()`, `ws_wtable_may(…, 'read')`), 200 at most; the canvas draws by the same rule. `ready` false when `pg_data_user_may()` or `pg_data_site_ready()` says no. Until #16077: managed tables only.
- `pg_data_view_widget_tables_shape()` (pure): a table is `open` when its View level is above Nobody and it opens at least one column the site reads (`pg_data_view_open_ids()`); else `closed`, with no column listed and its columns never read.
- An open table lists only its open columns: id, name, type, `number` (`ws_wtable_total_type()`), `ops` (the filter comparisons its type takes, with their words), a status column's `choices`. A closed column's name never leaves the server.
- "Data table" lists open tables; closed ones sit disabled under "Closed to the site". The panel never opens a table: its hints point to Data tables › Share › Site access. A stored table the person does not read shows as "Table #n (not one you read)", never by name.
- Asked again when the panel is drawn 30 s after the last answer (`_sdDataViewTablesGet()`), the canvas's views with it.

## What does the panel hold, top to bottom?
- "Data table", "Show as" ("As a chart" / "As designed rows" / "As a ready table" while stored / "Only JSON"; `data-view-widget-rows-editor.md`), "Also add as JSON" (`data-view-widget-json.md`).
- A chart: "Kind" as five cards ("Bar chart", "Stacked bar", "Line chart", "Area chart", "Donut chart"), "Labels" (one column), "Values" (number columns, five at most, a donut one; hidden when Group is Count), "Group" and "Sort" as lists, "Direction" as two segments.
- Wide controls stand under their label (`sd-row-stack`) to fit the 390 px panel. Not "Chart" / "Area" (Turkish "Tablo" / "Bölge" elsewhere).
- A table or Only JSON: "Columns", an ordered check list with up and down, twelve at most.
- Then "Rows" (0-50 labels, 0-100 rows), "Filter" (three conditions: column, comparison, value; a checkbox as Ticked / Not ticked, a status by its choices, money in cents), "Title" (120 letters), and for a chart "Colours": Automatic or up to five swatches in the order ticked, from the worn palette (main, second, accent) and Bootstrap's Success, Info, Warning, Danger.
- `_sdDataViewPanel()` draws it in the "Data Settings" card; `_sdDataViewWire()` wires the `data-sw-dv*` controls.

## How is a write kept valid?
- Every control writes through `_sdDataViewWrite()`: `_patchSysCfg()` with the change, then `_sdDataViewFit(cfg, table)` (pure), then the panel and canvas redrawn.
- The fit keeps label, values, columns and filter on open columns only; a new chart takes the first column that is no number as labels and the first number column as value; no number column means Group Count; a table with no columns shows every open one; a condition with a comparison its column does not take is dropped; colours only `#rrggbb`; the limit in range. Without the table's columns (not read yet, not offered) it leaves the description as it is.
- Another table clears label, values, columns and filter (another table's column ids).
- A checkbox condition stores `1` or `0` as the site reads it (empty is unticked, `ws_wtable_where_value()`); a new one starts at `1`, "Ticked" (`_sdDataViewWhereStart()`). Before #16035 it stored empty: the site showed unticked rows.

## Where is it tested?
- `tests/data_view_panel_test.php` (shape, `_sdDataViewFit()` under Node, wiring); the read rule in `tests/data_view_widget_test.php`.

Related: docs/memory/designer/data-view-widget.md, docs/memory/workspace/data-view.md, docs/memory/workspace/data-site-overview.md
