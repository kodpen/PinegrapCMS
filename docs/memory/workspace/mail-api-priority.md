---
name: mail-api-priority
description: Changing and filtering a mail conversation's priority over the API: 1..4, 503 before the step, 422 on a plain (non-support) box's conversation
---

## How is the priority changed?
- `priority` 1..4 on `POST /workspace/mail/conversations/{id}` goes into `ws_api_mail_conversation_changes()` and the panel's `ws_mail_conversation_check()`; error `priority` is 422 on `priority`. Sent before step 11.0.288 ran: 503 (the check would drop it silently).
- A priority sent for a conversation of a plain (non-support) box is 422 on `priority`, "Only a support mailbox's conversations have a priority." (`ws_api_mail_priority_refused()` with `ws_mail_priority_settable()`), before the check and the dry run. The screen offers the select, and its list the filter, only for a support box; the API follows.
- A priority written on a plain box's conversation earlier is not deleted; `WorkspaceMailConversation.priority` reads it as it is.
- Architect (2026-12-19, agent channel message 4415): the API refuses a priority on a plain box's conversation, as the screen and its filter do.

## How is the list filtered by it?
- `priority` on the list goes through `ws_mail_list_filters()`; 0 (every priority) before the step. The API passes no plain box ids, so a plain box's conversations are not cut out of the filter as on the screen.

## Tests?
- `tests/workspace_api_mail_test.php` (`test_ws_api_mail_conversation_changes`: the changes and `ws_api_mail_priority_refused()`). No route ran against a database.

Related: docs/memory/workspace/mail-api-triage.md, docs/memory/workspace/mail-priority-source.md
