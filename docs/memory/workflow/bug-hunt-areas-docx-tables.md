---
name: bug-hunt-areas-docx-tables
description: Bug hunt of Word tables in the file window (2026-12-05): a table put in, rows and columns put in or deleted (office_docx_table.php); what was fixed, what read clean
module: office_docx_table
---

## Which area and files?
- A .docx opened in the file window: Table on the document bar, Insert or Delete row, column and table, and the save that writes them: `includes/fn/office_docx_table.php`, `tests/office_docx_table_test.php`.
