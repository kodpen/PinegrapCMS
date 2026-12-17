---
name: workflow-tables-later
description: What Data tables still leave out: saved views (owner: no table), table versions, a share's bell line naming the table, a filter on the Board; where the built parts went
---

## What is still left out?
- Saved views of a table. Owner (2026-12-15, agent channel poll message 2460): no table for them (`workflow/decisions-made-schema-71.md`). The filter, the sort and the column a view reads are chosen at each opening and carried in the address; a place elsewhere (a column, a setting, a JSON key) is asked again.
- Table versions.
- A share's bell line that names the table: `ws_inbox` has no table column, so the line names only the kind (`workflow-tables-screen.md`); a column is a schema question.
- A filter on the Board: Table, Calendar and Gallery take the query bar's filter and sort, the Board reads every row and its head hides "Filter" (`workflow-table-board.md`, `workflow-tables-views-hunt.md`).

## What of the earlier list was built?
- Owner (2026-12-15, agent channel message 2447): "tespit edilenler girsin", on the list this file kept. Built in 2026.11.0:
- The search pickers of person and record link cells (#15613, `workflow-tables-pickers.md`).
- Download as Excel or CSV, all rows or only what the filter shows, and `GET /workspace/tables/{id}/export` (#15661, `workflow-tables-export.md`).
- The Calendar view (#15687, `workflow-table-calendar.md`) and the Gallery view (#15700, `workflow-table-gallery.md`).
- The "My tables" card on Today (#15723, `workspace-today-tables.md`).
- The CRM pipeline as a table, not a module (`workflow/decisions-made-product-11.md`, #3797): the Sales pipeline starter, opening on the Board (#15615, #15629, `workflow-table-starters.md`), and the customer card's Table rows (`workspace-customer-card-table-rows.md`). A row's record links are in `ws_refs` since #3135 (`workspace-ref-sources.md`).
- Earlier: the import route (`workflow-tables-import.md`) and the bin for deleted tables and rows (`workflow-tables-bin.md`).

## Where did the rest go?
- Canvas, table automations and workflow mode: `workspace-flows-decisions.md`. Scheduled-actions API: `workspace-scheduled-actions-api.md`, `workspace-scheduled-draft-proposals.md`.
- The map of every table file: `workflow-tables-overview.md`.
