---
name: workspace-office-file-api
description: GET /workspace/messages/{id}/file/office (PR #14287): an Office file read as a sheet's cells, a document's paragraphs or slides, through the preview's reader
---

## What does the route answer?
- `GET /workspace/messages/{id}/file/office` (`workspace.messages.file.office`, `workspace:read`, an MCP tool): the file a message carries, read for an agent instead of the 1 MB of base64 bytes `GET …/file/content` gives. Access is that of `…/file/content` (`ws_api_message_file_or_404()`, direct messages through `ws_api_direct_reads_open()`).
- `kind` says which list is filled: `spreadsheet` (.xlsx, .xls, .ods, .csv, .tsv) fills `sheets`, `sheet`, `range`, `cells`; `document` (.docx) fills `paragraphs`, `paragraphs_total`; `presentation` (.pptx) fills `slides`. The others are empty, never missing.
- `format` is `pg_office_preview_kind()`; `version` the sha1 of the bytes (`pg_office_version()`) for the kinds an edit takes (`pg_office_kind()`: .xlsx, .docx and their variants), empty for the others; an edit hands it back (`workspace-office-file-writes-api.md`).

## Which reader does it use?
- The channel preview's: `pg_office_read()` as `ws_file_office` calls it, a document with `edit` true so each paragraph carries its position. A presentation goes to `pg_office_pptx_read()` alone: `pg_office_read()` adds the Slides tab's design read, which no list here uses. No second parser: the module only shapes the reader's answer.
- A document's paragraphs come from the reader's safe HTML (`ws_api_office_paragraphs()`, DOM over its own output): `heading` (level 1-6), `paragraph`, `list_item` (`list` bullet or numbered, level from `office-lvl-N`), `table_row` (`cells`, text joined by a tab, `p` -1), `picture` (its description, before the block holding it).
- Text is plain: a tab `\t`, a line break `\n`. `p` is the position among all `w:p` that `ws_file_office_save` names (`platform/office-paragraph-edits.md`); -1 where the reader gave none.
- A table cell's paragraphs are lines (`\n`) of the cell; a table inside it is read there, rows as lines, cells parted by a tab, never as rows of the outer table (PR #14450).

## How is a sheet chosen and cut?
- `sheet` by its exact name (422 on `sheet` otherwise); left out, the first shown sheet, else the first. `sheets` lists all, hidden ones flagged.
- `range` in A1: `B2:D40`, `C:C`, `3:3`, `B7`; dollars and case ignored; a sheet name inside or a side open at one end is 422 on `range`, checked before the file is read.
- `cells` holds only cells with a value or a formula waiting for its result (`waiting`), row by row: `ref`, `value` as stored (the reader's dates and numbers), `shown` as the sheet formats it (the reader's `show`, else the value). At most `WS_API_OFFICE_CELLS_MAX` (5000) an answer; past it, or past the reader's limits (`platform/office-files.md`), `truncated` is true.
- A document pages with `offset` and `limit` (default 200, at most 1000); slides are not paged (the reader's own limits hold).

- `encoding` (#20802): the set a .csv is read in, the names of the "Character set" choice (`ws_api_file_set_param()`); a set the file cannot be in is 422 on `encoding` with the line, where the preview draws marks. The answer names the set used, null for other kinds.

## What is never in the answer?
- No bytes: a picture of a document or slide is listed by its description, the reader's `data:` source left out.
- Refusals: no file or no read rights 404; a file of another kind, too large or damaged 422 on `id` with the reader's error.

## Where are the tests?
- `tests/workspace_office_file_api_test.php`: the route's row, the range, the sheet chosen, the cells of a range, paragraphs over a document the test writes, slides without picture bytes.
