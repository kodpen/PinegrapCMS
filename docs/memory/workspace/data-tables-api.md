---
name: data-tables-api
description: Data tables in the external API and MCP with the Workspace off: the data module of api_modules(), what it merges (32 table routes, row events, objects), its scope row and ceiling, how it is tested
module: data_tables
---

## Do the table routes answer with the Workspace off?
- Yes, once Data is on (`pg_data_enabled()`, `data-tables-gate.md`). `api_modules()` lists a `data` module, on when `api_modules_data_alone(WORKSPACE_ENABLED, pg_data_enabled())` (pure): Workspace off and the four tables there. With the Workspace on, its own `includes/workspace/api.php` carries the tables as before.
- Its file `includes/workspace/api_data_alone.php` (prefix `ws_data_alone_`) loads `includes/workspace/api.php` and picks from its lists, as the flows module does (`automation-flows-api.md`); nothing is copied, no route, object, event or tool is renamed.

## What does it merge?
- The 32 routes whose id starts with `workspace.tables.`, `workspace.table_columns.`, `workspace.table_rows.` or `workspace.table_shares.` (`ws_data_alone_route_prefixes()`): tables, the bin (`/workspace/deleted-tables`), import, export, card, the draft flow, columns, rows and shares, under the Workspace's own `workspace:read` / `workspace:write`.
- The four row events `workspace.wtable.row.*`, with their scopes.
- The objects `WorkspaceTable*` and `WorkspaceDeletedTable`, plus every object a picked route or object names (`ws_data_alone_named_objects()`): `POST /workspace/tables/{id}/flow` returns a `WorkspaceFlow`, so the flow objects come too even with the flows module off. Keyed contributions merge once, so both modules on is no clash.
- A new table route keeps one of those id prefixes, or it stays dark with the Workspace off (`tests/data_tables_api_test.php` fails for a `/workspace/tables…` or `/workspace/deleted-tables…` path left out).
- What lives in a channel (a channel's table, its card, sharing in a channel) answers as the handlers already do; the screen's channel rules are DT11's (`plans/data-on-site-move.md`).

## Which scopes are offered?
- One row on the Application Access screen, "Data tables", holding `workspace:read` and `workspace:write`; ceiling `ws_owner_scopes()` kept to those two (a member of the team, as `pg_data_user_may()`).
- Scope rows merge by key, the first read wins: the flows module comes first, and its row then says "Automation flows and data tables" (with mail: "Automation flows, data tables and e-mail"). The data row shows only with flows off and mail off.

## How is it tested?
- `tests/data_tables_api_test.php`: the switch, the 32 routes and their scopes, every table path picked, the events, every named object merged, the scope row, the ceiling and the flows row naming the tables.
