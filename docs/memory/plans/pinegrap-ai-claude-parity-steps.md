---
name: pinegrap-ai-claude-parity-steps
description: Steps PP1-PP3 of plans/pinegrap-ai-claude-parity.md: the register held by a test, the inputs (images, files, PDFs), the read families Pinegrap AI lacks
---

## What does PP1 change?
- `ws_ai_parity()` (`ai_parity.php`): the families of `pinegrap-ai-claude-parity-census.md`. Each holds route ids of `api_all_routes()`, Pinegrap AI's tools, or `not_for` with its reason. `ws_channel_tools()` is folded in.
- `tests/workspace_ai_parity_test.php`: every route is in one family; a family Claude has needs a tool or a reason; every tool named exists; a route added later fails until placed.
- The register is drawn as one line per family under the Pinegrap AI card (Site Settings > Assistants and agents).
- About 600 lines; no schema.

## What does PP2 change?
- Images: #17190.
- `read_file` (message id; `ai_files.php`): text and office files through `ws_file_text_read()`; a PDF as a `file` part the gateway turns into a document; within the asker's rights and a size limit.
- Claude's `files_unread` rule holds for Pinegrap AI: an answer to a request whose files it never read is sent back once.
- About 800 lines; no schema.

## What does PP3 change?
- Each read family the census marks missing gets a type of `search_records` / `read_record` (`ws_ref_types()`), or a read tool where a record is not a tag: a file's content, calendar events, a note, an ERP report, a translation's progress, a store setting.
- Every read checks the app's scope first. Without it the answer names the permission to grant, as the binding rule says.
- Split into PP3a (store and content) and PP3b (Workspace, ERP, translations) when over 1,000 lines; no schema.
