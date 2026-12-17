---
name: workflow-tables-overview
description: Map of the Data tables (workflow tables) files: what a table is, the decisions that bind it, what every view and change keeps, which file holds each part, what is left out
---

## What is a Data table?
- A table a team builds under "Data" in the panel: typed columns, at most 5,000 rows, shared with people or a channel, read and written by flows, the external API and MCP, and by the site pages it is opened to. Code, tables, routes and events keep the `ws_wtable*` and `workspace.tables` names.
- The schema is in `workflow-tables.md`; this file is the map.

## Which decisions bind it?
- Owner (2026-11-09): tables behave like SQL tables (`workflow/decisions-made-product-40.md`); the rules every new part keeps: `workflow-tables-relational.md`.
- Architect (2026-10-30): a pipeline is a table with a status column and a contact record link, no CRM module (`workflow/decisions-made-product-11.md`).
- Owner (2026-12-15): no table for saved views (`workflow/decisions-made-schema-71.md`).
- Owner (2026-12-17): Data stands outside the Workspace, its names kept (`workflow/decisions-made-workspace-76.md`, `data-tables-gate.md`).

## What does every view and change keep?
- The screen is server-drawn: a change is a posted form handled by a `ws_wtable_*` store function with its rights, limits and `changed_meanwhile` (`workflow-tables-screen.md`). A view only changes what is read and how it is shown.
- The query bar's filter and sort apply on Table, Calendar and Gallery; the column a view reads (a date, a picture) is chosen in the view's own bar. All of it is carried in the address; nothing is saved. Rows page by 100.

## Which file holds what?
- Store: `workflow-tables.md`, rows `workflow-table-rows.md`, `workflow-table-row-stores.md`, `workflow-table-row-numbers.md`, shares `workflow-table-shares.md`, a channel's table `workflow-table-channel.md`, the bin `workflow-tables-bin.md`, `workflow-tables-bin-screens.md`.
- Columns: `workflow-tables-column-type.md`, `workflow-tables-column-rename.md`, `workflow-tables-column-options-convert.md`, `workflow-table-key-column.md`, `workflow-tables-row-links.md`, `workflow-tables-lookup.md`, `workflow-tables-rollup.md`, `workflow-tables-lists.md`, `workflow-tables-numbers.md`.
- Filter and sort: `workflow-tables-conditions.md`, `workflow-tables-query.md`.
- The Data list: `workflow-tables-data-list.md`, `workflow-tables-data-list-phone.md`, `workflow-tables-data-bulk-delete.md`; the New table window's starters `workflow-table-starters.md`.
- A table's page: `workflow-tables-screen.md`, the head `workflow-tables-screen-bar.md`, the grid `workflow-tables-grid.md`, `workflow-tables-grid-drawer.md`, `workflow-tables-grid-order.md`, the pickers `workflow-tables-pickers.md`, the phone `workflow-tables-table-phone.md`.
- Views: Board `workflow-table-board.md`, Calendar `workflow-table-calendar.md`, Gallery `workflow-table-gallery.md`.
- In and out: `workflow-table-import.md`, `workflow-table-import-values.md`, `workflow-table-import-notes.md`, the import route `workflow-tables-import.md`, the downloads and export route `workflow-tables-export.md`, the API and MCP `workflow-tables-api.md`, `data-tables-api.md`.
- Elsewhere: "My tables" on Today `workspace-today-tables.md`, the customer card's Table rows `workspace-customer-card-table-rows.md`, flow boxes `workspace-flows-row-box.md`, `workspace-flows-rows-get-box.md`.
- On a site: `data-site-access.md`, `data-site-access-tab.md`, `data-site-access-api.md`, `data-site-rows.md`, `data-site-writes.md`, `data-site-script.md`, `data-view.md`. With the Workspace off: `data-tables-gate.md`, `data-tables-screen.md`.
- Bug hunts: `workflow-tables-views-hunt.md`, `data-list-hunt.md`.

## What is left out?
- Saved views, table versions, a bell line naming the table, a filter on the Board: `workflow-tables-later.md`.
