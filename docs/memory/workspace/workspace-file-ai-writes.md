---
name: workspace-file-ai-writes
description: Pinegrap AI proposes a file posted in a channel and a message's file edited, replaced or copied (PP5e); permissions; Claude's routes
---

## What can Pinegrap AI write here?
- Through `propose_change`, as two kinds of `ws_change_types()` (`includes/workspace/ai_file_kinds.php`, joined by `ws_ai_wk_kinds()`). The person who asked applies each in their own name.
- `channel_file` create: channel_id and one of file_id (a file of the file manager, `ws_library_send_check()`), new (xlsx or docx, `pg_office_new_bytes()`), or name with content (a text file it writes, at most 128 KB of text); text beside it, parent_id to answer a message. Posted by `ws_message_send_file_bytes()`.
- A name given with file_id or new is the name it is posted under (`ws_ai_wf_channel_name()`); the File Manager's file keeps its own, as the message carries a copy. Another extension than the file's, or a slash, is refused when it is proposed: the card shows no name Apply does not use (issue #22718, PR #22882).
- `message_file` update, on a message whose file read_file read whole (`message_file:ID` marked seen): one of cells (`{"B2": "42", "Sheet2!C5": "=SUM(C1:C4)"}`), paragraphs (`{"p3": "text", "after 5": "text", "delete 7": ""}`), content (a text file's whole new text), copy (an .xls written again as .xlsx). cells and paragraphs take version, content too when it replaces the file. content is written in the file's own encoding and never empty, as the text window saves it (`ws_ai_wf_text_bytes()`).
- The edit goes into a copy posted in reply (as `workspace.messages.file.office.edit`); replace true saves over the person's own file, the old one kept as its earlier version (`ws_message_file_replace()`). A copy is never saved over.

## How does it know the version and the paragraphs?
- read_file adds version for an .xlsx, a .docx or a text file, and reads a document with `[p N]` before each paragraph (`ws_ai_wf_read_extra()`, through `ws_api_office_paragraphs()`). A sheet stays as rows of cells by tab, the row number first.
- The cells and paragraphs are mapped by `ws_api_office_cell_changes()` / `ws_api_office_paragraph_changes()` and written by `ws_file_office_edited()`: the Site API's and the preview window's own checks. A version changed since is refused.

## Who may apply one?
- A team member who may post in the channel (`ws_can_post_channel()`); a replace only in their own message (`ws_message_file_replace_check()`); the upload checks (`ws_upload_check()`) and the message's (`ws_message_send_check()`, `ws_message_parent_check()`).
- Both kinds are classed asks in `ws_talk_leave_kinds()`: a file reaches the channel's members at once, so no leave applies one.

## Which permission does it ask?
- workspace:read and workspace:write (`ws_ai_wf_scopes()`), the scope of the seven file routes; the plan's `workspace:files` is no scope of the site. Without them `ws_ai_wf_scope_refusal()` answers propose_change with the permission and the Pinegrap AI row of Site Settings > Assistants and agents.

## What does Claude use?
- Its routes: `workspace.files.create`, `workspace.channels.library_files.create`, `.office_files.create`, `workspace.messages.file.replace`, `.file.office.edit`, `.office.replace`, `.office.copy`; `workspace.changes.propose` takes both kinds.

## What is still open?
- Nothing: `ws_change_check()` asks `ws_ai_wf_check()` when the change is proposed, and the writers check again. Pinegrap AI gives `version` and the edit one by one: `workspace-change-moves.md`.
- Tests: `tests/workspace_ai_file_kinds_test.php`. Not run against a database: the writers' posts and replaces.

Related: agenda-file-note-ai-hunt.md, docs/memory/api/workspace-office-file-writes-api.md, workspace-office-edits.md, pinegrap-ai-workspace-writes-more.md, pinegrap-ai-parity-writes.md
