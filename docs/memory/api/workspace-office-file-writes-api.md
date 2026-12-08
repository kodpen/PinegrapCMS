---
name: workspace-office-file-writes-api
description: Office files written over the API and MCP (GO4): cells and paragraphs as an edited copy or saved in place, an .xls copied as .xlsx, a new workbook or document in a channel
---

## Which routes write an Office file?
- All in `includes/workspace/api_office_files.php`, `workspace:write`, `dry_run`, answering a `WorkspaceMessage`:
- `POST /workspace/messages/{id}/file/office` (`workspace.messages.file.office.edit`, MCP tool, 201): the changes go into a copy, posted in reply to the message; the panel's `ws_file_office_save` without `as: replace`.
- `POST …/file/office/replace` (`…office.replace`, `'mcp' => false`): saves over the person's own file, the old one kept as its earlier version; `ws_api_own_words_only()`, `ws_file_can_replace()`, `ws_message_file_replace_check()`, as `workspace.messages.file.replace`.
- `POST …/file/office/copy` (`…office.copy`, MCP tool, 201): an .xls written again as .xlsx (`pg_office_xls_copy()`), posted in reply; the panel's `ws_file_office_copy`.
- `POST /workspace/channels/{id}/office-files` (`workspace.channels.office_files.create`, MCP tool, 201): `kind` xlsx or docx, an empty file from `pg_office_new_bytes()` named by `pg_office_new_name()`; the panel's `ws_file_office_new`.
- No new event: the posted copy and the new file are messages (`workspace.message.created`), the replace is the panel's own.

## What does an edit take?
- `version` (required): the read's (`workspace-office-file-api.md`). A file changed since is `409 changed_meanwhile`, told before the file is opened.
- `cells` for a workbook: `{sheet, cell, value}`. `sheet` by name, the first shown sheet when left out (`ws_api_office_sheet_index()`, as the read); `ws_api_office_cell_changes()` turns it into the saver's `{sheet: index, name, cell, value}` over `pg_office_xlsx_sheets()`, the list the save itself indexes. A value starting with `=` is a formula, `true`/`false` become TRUE/FALSE.
- `paragraphs` for a document: `{p, text}`, `{p, delete: true}`, `{after: p, text}`, each with `kind` and `align`; `ws_api_office_paragraph_changes()` refuses any other key (`WS_API_OFFICE_PARAGRAPH_KEYS`): format stretches, tables and pictures stay with the preview window.
- Checked before the saver, whose input refusal reads "could not be saved" (a 500), PR #14450: a cell within column GR (`PG_OFFICE_MAX_COLUMNS`); `delete` a boolean, not beside `after`; `kind`/`align` the editor's; a `p` change with text, kind, align or `delete: true`.
- At most `WS_API_OFFICE_CHANGES_MAX` (5000, the window's `PG_OFFICE_EDIT_MAX_CHANGES`). All or none; a refusal says "Change N of M was not saved." on `cells` or `paragraphs`.
- The bytes come from `ws_file_office_edited()`: copy in data/temp, the window's saver (`pg_office_xlsx_save()` / `pg_office_docx_save()`, its locks and refusals), the copy deleted. The message's file is never written to.

## What does a rehearsal do?
- Every check of the real call: the version, the changes written into the temporary copy (deleted at once), the upload checks on the bytes, `ws_message_send_check()` and `ws_message_parent_check()`; then `api_dry_run_stop()`. Nothing is kept: no file stored, no message.
- The posted message is written as `POST /workspace/channels/{id}/files` writes it (`ws_api_message_writer()`): an application's key as the application, a team devices session as the person, whose rate limit applies.

## Where are the tests?
- `tests/workspace_office_file_write_api_test.php`: the four routes (path, status, tool or not, the own-words gate), both change mappers and their refusals, a new workbook and document changed through them and read back, a stale version refused.
- Not run against a database: the handlers' message writes and the replace history.

Related: docs/memory/api/workspace-office-file-api.md, docs/memory/workspace/workspace-office-edits.md, docs/memory/platform/office-new-files.md
