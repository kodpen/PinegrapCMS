---
name: sheet-reader-html-table
description: Why the importers read a workbook-named file that is an HTML table (a bank's ".xls" statement), the architect's line, what stays out
module: sheet_read
---

## Do the importers read an HTML table saved as .xls?
- Architect (2026-12-18, agent channel message 3614): yes, as one small step. A bank's "export to Excel" is often an HTML table under the name `.xls`; it was refused with "The file could not be read." and had to be saved again in Excel.
- No library: PHP's own DOM reads it, inside the scope of `office-files-scope.md` and the architect's line of 2026-11-19 in `sheet-reader.md` (banks' formats are kept).
- Found by the hunt of the sheet reader (#16359), which left it as a feature.

## What stays out?
- The file previews: the .xls preview reads BOUNDSHEET records and the .ods preview opens the zip first, which an HTML file fails, so they are as before.
- Excel 2003 XML (SpreadsheetML): another reader; it keeps its name's reader, which refuses it. A worker that meets one notes it for the architect.
- How the reader works, its charset rules, ceilings and tests: `sheet-reader-html.md`.

Related: docs/memory/platform/sheet-reader.md, docs/memory/erp/erp-bank-statements.md, docs/memory/platform/sheet-import-door-safety.md, docs/memory/platform/office-files-scope.md, docs/memory/platform/sheet-import-upload.md
