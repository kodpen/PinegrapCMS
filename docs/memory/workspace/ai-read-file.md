---
name: ai-read-file
description: Pinegrap AI reads a message's file with read_file (text, Office, PDF as a file part), within the asker's rights and size limits; its answer is sent back once when the request's files were never read
module: ws_file_groups
---

## What does read_file read?
- Tool `read_file` (message id), `includes/workspace/ai_files.php`, always offered (in no tool group), in `ws_ai_tool_names()`.
- `ws_ai_file_read_as()`: a text file (`ws_file_is_text()`, not csv/tsv) through `ws_file_text_read()`; an Office file (`pg_office_preview_kind()`: xlsx, docx, pptx, ods, xls, csv) through `pg_office_read()`, flattened by `ws_ai_file_office_text()` (a .docx as its paragraphs, each after its `[p N]`, which a `message_file` change names); a PDF as a file part. A picture is #17190's, not read here; a voice message's words are in the brief.
- Text given: as much of the start as one tool answer holds, 11,500 characters of its JSON (`WS_AI_ANSWER_MAX`, `ws_ai_file_text_answer()`; `ws_ai_tool_message()` cuts at 12,000). Past it `cut` is true with a note, and the file is not marked seen, so no `message_file` change may rewrite it. The same when the preview's reader stopped at its own limits (`truncated_by_reader`).
- A .csv or .tsv also gives its `version` and the `separator` it is written with (`ws_ai_file_sheet_facts()`), as a change writes it back as text; without the version saving over it was always refused.
- A file with no words says so in `note`: "The file is empty.", or, for an Office file, that it may hold pictures alone (a scan).

## How does a PDF reach the model?
- A tool result carries words only, so a PDF is a `file` part of a user message added after the turn's tool results (`ws_ai_file_parts_flush()`, before `ws_ai_save()`).
- The saved state keeps the part with `pg_message` (the message id) only; `ws_ai_http()` adds the bytes as `file_data` (`data:application/pdf;base64,…`) on each `/chat/completions` call (`ws_ai_file_parts_expand()`), so `ai_state` stays small. A PDF deleted since is said in words.
- The gateway turns the `file` part into a document (plan PP7: platform work). Limits: 4 MB a PDF (`WS_AI_FILE_PDF_MAX`), 3 PDFs a request (`WS_AI_FILE_PDFS_MAX`).
- A model assistant whose provider takes no PDF is told so instead (`ws_ai_file_pdf_taken()`, `model-assistant-pictures.md`).
- A locked (encrypted) PDF, or a file only named .pdf, is refused in words (`ws_ai_file_pdf_refusal()`): sent as a document, the model's service refuses the whole request.

## Whose rights?
- The asker's: the message not deleted, carrying a file, in a channel `ws_search_ai_channel_reached()` passes (open to Pinegrap AI, the asker reads it); a mailbox room (a mail's attachment) by `ws_can_read_channel()` alone, as read_mail_conversation reads it.
- The app lacking `workspace:read`: the answer names the permission and Site Settings > Assistants and agents.

## When is the answer sent back?
- Claude's `files_unread` rule (`agent-files-unread-refusal.md`) holds for Pinegrap AI: `ws_ai_files_answer_note()` in the answer branch of the loop. The request's files (`ws_ai_request_files()`; a voice message and a picture the model is shown are left out, `ws_ai_files_to_read()`) none read: the answer is sent back once naming each file and read_file (`ws_ai_files_unread_note()`); the next passes. Marks `files_read` / `files_warned` in the request's state, the agent rule's keys.
- A PDF read in the same turn as the answer: sent back until the model has seen it.
- Not for an MCP server's alias, the daily digest (no read_file there) or a flow's job (no message asked it), nor in the last two steps.

## What does the brief say?
- `ws_file_group_brief_lines($files, false)`: read each with read_file before answering, each line `name (kind, message N; read_file message N)`, and say when one cannot be read.

## Claude?
- Already has it: `GET /workspace/messages/{id}/file`, `/file/content`, `/file/office`, and its own files_unread. The register's Files family has read_file; its writes are PP5's.

## Tests?
- `tests/workspace_ai_files_test.php`; the brief in `tests/ws_file_groups_api_test.php`.
