---
name: sheet-reader-html
description: The sheet reader's HTML table (pg_sheet_html_rows()): a bank's "export to Excel" that is HTML under .xls/.xlsx/.ods, read by its content; rows, cells, charset, safety and ceilings
module: sheet_read
---

## When is a file read as an HTML table?
- Why, and the architect's line: `sheet-reader-html-table.md`. Turkish banks' "export to Excel" is mostly an HTML table named `.xls`; before, the bank import said "The file could not be read." and the person had to open and save it again in Excel.
- `pg_sheet_file_kind()` gives `html` when a file the importer already takes by its name (.xls, .xlsx, .xlsm, .ods) starts, after a byte order mark, white space and comments, with `<html`, `<!doctype html`, `<head`, `<body`, `<meta`, `<title`, `<style` or `<table` (`pg_sheet_head_is_html()`).
- A file named `.html` is not taken (`pg_sheet_kind()` gives ''). Excel 2003 XML (`<?xml` with a `Workbook` element) is not HTML and keeps its name's reader, which refuses it.
- `pg_sheet_names()` gives one sheet (`Sheet1`), so the sheet question is never asked. Sheet 1 or later is `sheet`.

## What are its rows and cells?
- Every `tr` that holds no other `tr`, in document order: a row holding a nested table gives way to that table's rows. A `tr` with no `td`/`th` child is not given; row keys count only the rows given.
- Each `td`/`th` is a text cell (`t` `s`) with the bank's text: script, style and template left out, `br` and blocks (`p`, `div`, `li`) a space, white space and no-break spaces collapsed, ends trimmed. A `colspan` (held to 1000, as browsers hold it; 0 or missing is 1) is followed by empty text cells. `rowspan` is not filled down.
- Dates and amounts stay text: the bank import reads them as it reads a CSV's (`erp/erp-bank-statements.md`), and cuts the title block as for every format.

## Which charset?
- `pg_sheet_html_charset()` follows the incoming mail's order: the byte order mark (UTF-8, UTF-16LE/BE); then UTF-8 when the file holds an 8-bit byte and is wholly valid UTF-8; then a meta tag's `charset=` in the first 8 KB; else `pg_mail_charset_to_utf8($text, '')`: valid UTF-8 kept, anything else in the code page of the site's own language (`core/text-file-code-pages.md`).
- A meta naming UTF-16/UTF-32 in a file without a mark is read as UTF-8 (the meta was readable as ASCII). Only a 7-bit file follows its meta whatever it says (UTF-7, ISO-2022-JP).
- Why: Windows-1254 Turkish is in practice never valid UTF-8, while a file converted to UTF-8 often keeps its template's old `windows-1254` meta, which read "Açıklama" as mojibake. The decision: `sheet-reader-html-table.md`. The mail parser (`mail_parse.php`) writes the same rule; no shared function yet (#16445).
- The UTF-8 text is handed to libxml with every non-ASCII character as a character reference and the meta tags' charset renamed, so libxml's own encoding guess cannot change a letter.

## Is it safe, and what are its limits?
- Parsed by `DOMDocument::loadHTML()` with `LIBXML_NONET`; only text nodes are taken, so nothing in the file is fetched or ever shown as HTML. No library is added.
- A file over `PG_OFFICE_MAX_DOM` (8 MB) is `large` before it is read; the cells made (every colspan slot counted) are held to `PG_SHEET_ODS_MAX_CELLS` and rows times the widest row to `PG_SHEET_ODS_MAX_RANGE`: past them `large`, "The file is too large." in the bank import. HTML with no table row is `read`.
- The file previews are unchanged: the .xls preview reads BOUNDSHEET records first and the .ods preview opens the zip first, which an HTML file fails.

## Where are the tests?
- `tests/sheet_read_html_test.php` (kind, rows, colspan, nested table, charsets and valid UTF-8 before the meta, nothing fetched, ceilings, names); `tests/erp_bank_import_test.php` reads `tests/fixtures/erp_bank/statement_html.xls` (Windows-1254, as a bank writes it) and its UTF-8 copy to the same dates, descriptions and amounts as `statement.xlsx`.
