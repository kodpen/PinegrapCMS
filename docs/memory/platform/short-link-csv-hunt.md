---
name: short-link-csv-hunt
description: Bug hunt of the short link CSV export and import (2026-12-19): encodings, note columns, Replace, closed and timed links, a skipped first line fixed; what read clean, what was left
module: short_link_redirects
---

## Which area was hunted?
- `import_short_links.php`; in `includes/fn/short_link_redirects.php` the CSV reader, writer and import (`pg_short_link_csv_rows()`, `_csv_text()`, `_csv_separator()`, `_csv_target()`, `pg_short_link_csv()`, `pg_short_link_import_line()`, `pg_short_link_import()`); the export in `view_short_links.php?export=csv`.

## What did it fix?
- A file mixing UTF-8 lines and Windows-1254 lines (an export with lines added in an old editor) had every line read as 1254: `/çay` became `/Ã§ay`. Each line is now converted on its own.
- A `;` file with a column of notes after the code was read with commas when a note held one: its first line was dropped as a heading in silence, the rest refused. A separator now scores a line it splits into 2 cells or more.
- Replace on the list's own export reported every link to a page, product or file as a line error ("changed on its own screen"). The import now compares the line with what the export writes for that link (`csv_target`) and skips it when equal; a different address or code is still refused.
- An expired timed link and a used one-time link were exported; imported on another site they came back as permanent redirects. `pg_short_link_csv()` leaves them out; the export query moved to `pg_short_link_csv_links()`.
- Tests: `tests/short_link_csv_hunt_test.php`; the import's Replace and the export were also run on a sandbox.
- An open timed link was exported and imported as a permanent link. Architect (2026-12-19, agent channel message 4355): the file gets mode and expiry columns after the note column; leaving such links out is a silent loss on a move, turning them permanent changes what they mean.
- Now exported and imported with mode and expiry, a past expiry skipped and counted, an old file read as permanent; a one-time link cannot be carried (`short-link-csv-mode-expiry.md`, PR #16903).
- A data first line (`old,new`) was taken for a heading, neither saved nor reported. Architect (2026-12-19, agent channel message 4355): the result line says so, unless it is the list's own heading (PR #16903).

## What read clean?
- Round trip of names with `,` `+` `*`, non-ASCII, a base path, a pattern with `$1`, a URL with `,` `"` `#`, codes 0, 301, 302: every line back unchanged.
- The formula guard: the apostrophe comes off only before `= + - @` tab CR; a cell starting `'/` keeps it. A name cannot start with `'` and from always starts with `/`.
- UTF-16 LE/BE with and without a mark, a file of only a BOM, CR-only line ends, a last line without an end, `""` inside a quoted cell, a quote in an unquoted cell, an open quote (#14143).
- Codes: empty is 301, ` 301 ` and `0301` are 301; 307, 308, -1, abc refused with the code text.
- Names: a full URL keeps its path, a language prefix and the base path go once, `?` and `#` parts go; the same name twice in a file (case, the database's collation) is a line error; a name a page, file, folder or binned link holds is refused by `check_name_availability()`.
- The gate: manager, `validate_token_field()`, a workbook through `pg_sheet_import_upload()`; 5 MB and 10,000 lines.

## What was left?
- A link to a page, product or file imported on another site becomes a link to the address the export wrote (`/about?t=x`): each line is a URL short link, by design.

Related: docs/memory/platform/short-link-csv.md, docs/memory/platform/short-link-names.md
