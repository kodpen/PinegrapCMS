---
name: short-link-csv
description: Short links as a CSV file (2026.11.0): the list's export (from,to,code,note,mode,expiry), import_short_links.php and its line rules, the reader's encodings, separators and heading, the formula guard.
---

## Why is there a CSV file of short links?
- A site that moves keeps hundreds of old addresses; they arrive as a spreadsheet (from, to, code). Redirects are short links (`short-link-redirects.md`), so the short link list exports and imports them.

## What does the export write?
- `view_short_links.php?export=csv` -> `pg_short_link_csv()`: `from,to,code,note,mode,expiry`; from = PATH + name, to = the URL as entered or the path of the page, product group, product or file (a page with `?t=` for its tracking code), code = the stored answer, note empty, then mode and expiry (`short-link-csv-mode-expiry.md`).
- Every cell but the code is quoted; a cell that starts with `= + - @`, tab or CR gets an apostrophe (`csv_cell()`) so a spreadsheet shows it instead of running it. BOM and CRLF, for Excel.
- Named, open links only: a binned one is left out, an expired timed link and a used one-time link are dropped (closed); a one-time link is never written. The rows come from `pg_short_link_csv_links()`.

## How does the import read a file?
- `pg_short_link_csv_rows()`: text from `pg_short_link_csv_text()`: UTF-16 (Excel's "Unicode Text", `FF FE`; `FE FF`, mark read by `pg_csv_utf16_mark_encoding()`; without a mark told by its NUL bytes) converted, BOM dropped, a line that is not UTF-8 read in the site language's page (`core/text-file-code-pages.md`), line by line so a file mixing both keeps its UTF-8 lines. Empty lines skipped; the formula guard's apostrophe comes off.
- A first line whose second cell holds no `/` is a heading, skipped; the result line says "The first line was taken for a heading…" unless it holds the list's own names (`pg_short_link_csv_heading_is_own()`).
- Each line of the file is read on its own (no name or address holds a line break): a quote left open spoils only its line, and a line number is the file's (#14143; before, the lines after an open quote went into its cell, neither saved nor reported).
- The separator (`pg_short_link_csv_separator()`): of `,` `;` tab, the one that splits most of the first 20 lines into 2 cells or more (the note column is ignored), the comma first on a tie.
- Before #1030 a UTF-16 file failed every line (NUL bytes); a `;` file whose first line held a comma was read with commas.

## What does a line do?
- `import_short_links.php` (manager, after 11.0.12) -> `pg_short_link_import()`: 5 MB and 10,000 lines at most. Each line is a URL short link: name from the first cell (`pg_short_link_name_from_address()`), address checked by `pg_short_link_url_problem()`, code 301 when empty, 0 and 302 accepted.
- A name a page, file, folder or binned short link holds is a line error. A live short link of the same name (`pg_short_link_key()`, the database's comparison) is skipped; with Replace a link to an address gets the new address and code (one that has them already is skipped, not written), a link to a page, product or file never: a line that differs from what the export writes for it (`csv_target`) is a line error, the export's own line is skipped.
- A name an earlier line of the same file saved is a line error naming that line (`pg_short_link_import_line()`, #14143): `/urun.php?id=1` and `/urun.php?id=2` are one name. Before, with Replace the second line was saved over the first.
- Loop checks run against one prepared set kept current line by line (`pg_short_link_prepare()`, `pg_short_link_prepared_put()`), so a file may chain its own addresses but not close a loop.
- The list screen reports added, changed and skipped counts and the first 20 line errors with their line numbers; when nothing is saved, the import screen does.

Tests: `tests/short_link_redirects_test.php` (reader, writer, round trip). `tests/short_link_import_test.php` (line reading, line checks). PRs: #699, #1030, #14143, #16903 (mode and expiry). Hunt: `short-link-csv-hunt.md`.
