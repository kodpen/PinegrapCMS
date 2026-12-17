---
name: workflow-tables-later
description: What workflow tables leave for later (T1-T6 done): saved views, table versions, the CRM pipeline
---

## What is still missing?
- Done: the Excel and CSV downloads, of what the filter shows too, and the export route (`workflow-tables-export.md`), the import route (`workflow-tables-import.md`) and the bin for deleted tables and rows (`workflow-tables-bin.md`).
- On a table's screen: saved views of a table (they need a table of their own, a schema question for the architect). The Calendar and Gallery views are done (`workflow-table-calendar.md`, `workflow-table-gallery.md`), and the Board keeps the filter (#16037, `workflow-table-board.md`), and the "My tables" card on Today (`workspace-today-tables.md`).
- Table versions; `ws_inbox` has no table column, so a share's bell line names no table (kind-only line, `workflow-tables-screen.md`).
- The CRM pipeline: a shared table with a status and contact-link columns plus flows (`workflow/decisions-made-product-11.md`, #3797). A row's record links are in `ws_refs` since #3135 (`workspace-ref-sources.md`), so the contact's screen and history find it.

## Where did the rest go?
- Canvas, table automations and workflow mode: `workspace-flows-decisions.md`. Scheduled-actions API: `workspace-scheduled-actions-api.md`, `workspace-scheduled-draft-proposals.md`.
