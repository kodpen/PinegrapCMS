---
name: bug-hunt-areas-wtable-import
description: Bug hunt of a file or note table brought into a workflow table (wtable_import.php, the API's workspace.tables.import, 2026-12-08): what was fixed, what read clean, what was left
---

## Which area and files?
- The import of a CSV, spreadsheet or note table into a workflow table: `includes/workspace/wtable_import.php`, the import route of `includes/workspace/api_wtables.php` (`ws_api_wtables_import()` and its helpers), tests `tests/workspace_wtable_import_test.php`, `tests/workspace_wtable_import_check_test.php` (`workspace/workflow-table-import.md`, `workspace/workflow-tables-import.md`).
- Hunted in the PR `[iş] Bug hunt — table import`.
