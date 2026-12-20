---
name: pinegrap-ai-claude-parity-steps
description: Steps PP1-PP3 of plans/pinegrap-ai-claude-parity.md: the capability register held by a test, the inputs (images, files, PDFs, voice), every read family Claude has
---

## What does PP1 change?
- `ws_ai_parity()`: one entry per capability family. Each holds Claude's way (route ids of `api_all_routes()`, MCP), Pinegrap AI's way (names in `ws_ai_tool_names()`) or `not_for` with the reason.
- Families: a resource of the API (orders, products, pages, contacts, forms, files, calendars, notes, tasks, ERP, translations, flows, mail), an input kind (image, file, PDF, voice), a channel tool (`ws_channel_tools()` folded in).
- `tests/workspace_ai_parity_test.php`: every route of `api_all_routes()` is in one family; a family Claude has needs a twin or a reason; a twin names a real tool. A route added later fails the test until it is placed.
- Site Settings > Assistants and agents shows the register as one line per family: Claude, Pinegrap AI, or why not.

## What does PP2 change?
- Images: #17190 (the asking message's, the one it answers, those named; `view_image`).
- Files: `read_file` (message id): text and office files through `ws_file_text_read()`, a PDF sent as a document part, under the asker's rights and a size limit.
- The rule Claude's answer keeps (`files_unread`) holds for Pinegrap AI too: an answer to a request with files it never read is sent back once to read them.
- Voice: the transcript is already read (`ws_voice_with_transcript()`); a voice file not yet written out is transcribed first, as Claude's brief has it.

## What does PP3 change?
- Each read family of PP1 without a twin gets one: a type for `search_records`/`read_record` (`ws_ref_types()`), or a read tool of its own where a record is not a tag (a file's content, a calendar's events, a note, an ERP report, a translation's progress).
- Reads stay under the asker's own rights and the app's scopes, as now.
- Tests: one read of each family, and a refusal outside the asker's rights.
