---
name: data-tables-api
description: Data tables in the API and MCP with the Workspace off: the data module, what it merges (34 routes, row events, objects), the channel parts refused (403), its scope row and ceiling
module: data_tables
---

## Do the table routes answer with the Workspace off?
- Yes, once Data is on (`pg_data_enabled()`, `data-tables-gate.md`). `api_modules()` lists a `data` module, on when `api_modules_data_alone(WORKSPACE_ENABLED, pg_data_enabled())` (pure): Workspace off and the four tables there. With the Workspace on, its own `includes/workspace/api.php` carries the tables as before.
- Its file `includes/workspace/api_data_alone.php` (prefix `ws_data_alone_`) loads `includes/workspace/api.php` and picks from its lists, as the flows module does (`automation-flows-api.md`); nothing is copied, no route, object, event or tool is renamed.

## What does it merge?
- The 34 routes whose id starts with `workspace.tables.`, `workspace.table_columns.`, `workspace.table_rows.` or `workspace.table_shares.` (`ws_data_alone_route_prefixes()`): tables, the bin (`/workspace/deleted-tables`), import, export, card, the draft flow, columns, rows, shares and site access, under the Workspace's own `workspace:read` / `workspace:write`.
- The four row events `workspace.wtable.row.*`, with their scopes.
- The objects `WorkspaceTable*` and `WorkspaceDeletedTable`, plus every object a picked route or object names (`ws_data_alone_named_objects()`): `POST /workspace/tables/{id}/flow` returns a `WorkspaceFlow`, so the flow objects come too even with the flows module off. Keyed contributions merge once, so both modules on is no clash.
- A new table route keeps one of those id prefixes, or it stays dark with the Workspace off (`tests/data_tables_api_test.php` fails for a `/workspace/tables…` or `/workspace/deleted-tables…` path left out).

## What answers 403 with the Workspace off?
- What lives in a channel or needs the Workspace, as the Data screen refuses it (`data-tables-screen.md`, owner 2026-12-17 in `workflow/decisions-made-workspace-76.md`): `POST /workspace/tables/{id}/card`, `/home` and `/flow` (task boxes need the Workspace), a new table with `channel_id` or `card`, a share with `target_type` channel, an import with `note_id`.
- `ws_wtable_api_switch_allows($route_id, $params, ws_enabled())` (pure, `includes/fn/data_tables.php`); the handlers call `ws_api_wtable_workspace_check()`, answering 403 forbidden "This needs the Workspace, which is switched off on this site.". The routes stay listed, so the answer names the reason. Reads and taking a channel share back pass.
- Before (fixed by #16029): with the Workspace off an application key made a draft flow of task boxes from a table, and the card and channel calls reached the channel code.

## Which scopes are offered?
- One row on the Application Access screen, "Data tables", holding `workspace:read` and `workspace:write`; ceiling `ws_owner_scopes()` kept to those two (a member of the team, as `pg_data_user_may()`).
- Scope rows merge by key, the first read wins: the flows module comes first, and its row then says "Automation flows and data tables" (with mail: "Automation flows, data tables and e-mail"). The data row shows only with flows off and mail off.

## How is it tested?
- `tests/data_tables_api_test.php`: the switch, the 34 routes and their scopes, the calls refused off and the handlers that ask, every table path picked, the events, every named object merged, the scope row, the ceiling and the flows row naming the tables.
