---
name: list-view-export-hunt
description: Bug hunt of "Export this view to Excel" on the panel lists after VX1–VX6 (2026-12-13): what was fixed, what read clean, what was left
module: list_view_export
---

## What did the hunt look at?
- The button and its wait (`assets/js/pg_list_table.js` `exportView()`), the server list action (`pg_panel_list_table_export()`), the printed list's ticket and second GET, the core (`includes/fn/list_view_export.php`), the files opened in a spreadsheet.

Related: docs/memory/ui/list-view-excel-export.md, docs/memory/ui/list-view-export-action.md, docs/memory/ui/list-view-export-printed.md
