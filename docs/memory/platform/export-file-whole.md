---
name: export-file-whole
description: ERP Audit Trail, Visitor Report, Orders and Submitted Forms exports (CSV and Excel): the file is sent only once every row was read; a failed read gives an error page and no file
---

## What does an export do when a read of its rows fails half way?
- No file is sent: the person gets the error page "The export file could not be created. Please try again." (500, or the busy page when the connection is lost). Export to Excel answers the same.

Related: docs/memory/platform/list-excel-export.md
