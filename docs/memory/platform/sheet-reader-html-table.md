---
name: sheet-reader-html-table
description: Why the importers read a workbook-named file that is an HTML table (a bank's ".xls" statement), the order its character set is chosen in, what stays out
module: sheet_read
---

## Do the importers read an HTML table saved as .xls?
- Architect (2026-12-18, agent channel message 3614): yes, as one small step. A bank's "export to Excel" is often an HTML table under the name `.xls`; it was refused with "The file could not be read." and had to be saved again in Excel.
- No library: PHP's own DOM reads it, inside the scope of `office-files-scope.md` and the architect's line of 2026-11-19 in `sheet-reader.md` (banks' formats are kept).
- Found by the hunt of the sheet reader (#16359), which left it as a feature.

## In which order is the character set chosen?
- Architect (2026-12-18, agent channel message 3696): as an unlabelled HTML part of a mail is read (`workspace/mail-parse-meta-charset.md`), one rule in both readers.
- The byte order mark first. A file with at least one 8-bit byte that is valid UTF-8 as a whole is UTF-8. Else the `meta` tag's label; one naming UTF-16 or UTF-32 in a file without a mark is read as UTF-8. Else valid UTF-8, else the code page of the site's own language (`core/text-file-code-pages.md`). A file of 7-bit bytes only follows its `meta`.
- Why: a Windows-1254 text with Turkish letters is not valid UTF-8, while a file turned into UTF-8 by a later step often keeps its template's old `meta`. Seen on 2026-12-18: a `meta` of windows-1254 over UTF-8 bytes read as "AÃ§Ä±klama".
- No shared function yet: the mail reader's file was held by another fix that day.
- Not in the code on 2026-12-18: the reader takes the `meta` before it tries UTF-8. Given out as one step, red test first; its PR corrects "Which charset?" of `sheet-reader-html.md` and removes these two lines.

## What stays out?
- The file previews: the .xls preview reads BOUNDSHEET records and the .ods preview opens the zip first, which an HTML file fails, so they are as before.
- Excel 2003 XML (SpreadsheetML): another reader; it keeps its name's reader, which refuses it. A worker that meets one notes it for the architect.
- How the reader works, its charset rules, ceilings and tests: `sheet-reader-html.md`.

Related: docs/memory/platform/sheet-reader.md, docs/memory/platform/sheet-reader-html.md, docs/memory/workspace/mail-parse-meta-charset.md, docs/memory/erp/erp-bank-statements.md, docs/memory/platform/sheet-import-door-safety.md, docs/memory/platform/office-files-scope.md, docs/memory/platform/sheet-import-upload.md
