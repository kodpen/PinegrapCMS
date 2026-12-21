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

## What does PP3c change?
- PP3a (#17269) and PP3b (#17279) landed. PP3b left out the reads whose rows are narrowed by the calling application: forms and their submissions (`api_forms_*` read `api_current_app()['owner']`), quote templates, the ERP dashboard and the cash reports (`erp_api_owner()`), volunteers, campaigns, and the rest of the plans family (my day, time, departments, commands, personal plans, meeting link).
- The row function takes the owner or viewer as a parameter: the route passes its application's, the assistant passes the asker. A panel request is never given a made-up application; PP3b's test that fails on `api_current_app()`, `erp_api_owner()` or `ws_api_viewer()` in a kind's handler stays.
- A report among them (ERP dashboard, cash) is read through `read_report` when it is one; the others through `read_module` or a record kind, as PP3b did. Scope first, then the asker's rights; nothing is written.
- Done when `ws_ai_parity()` names PP3 on no family. A kind that cannot be read without a decision is written into the PR with its reason, and asked. No schema. About 700 lines; after PP3b.

## What does PP3d change?
- PP3c (#17339) reads forms, campaigns, volunteers, quote templates and the ERP reports in the asker's name. Left of the plans family: my day, time, departments, commands, the plan board, the meeting link.
- The same way: the row function takes the viewer and the assistant passes the asker; scope first, then the asker's rights; nothing is written.
- The meeting link (architect, 2026-12-21): the asker's own only, read through the module's read with the asker's id. It gives what the person's booking page already publishes. `ws_api_person_only()` stays on the route, so an application key is still refused; the link's writes stay the person's.
- A person's own plans are not read: private is the owner's rule (`workspace/workspace-personal-calendar-rules.md`), and whether Pinegrap AI reads them for their owner is asked of him (agent channel message 4934). `ws_ai_parity()` names them as left out by that rule, not as PP3.
- About 400 lines; after PP3c.
