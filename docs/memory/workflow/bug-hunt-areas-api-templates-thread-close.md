---
name: bug-hunt-areas-api-templates-thread-close
description: Bug hunt of channel templates and of concluding/renaming a discussion and closing an approval request in the external API (2026-12-08, PR #14469): the one fault fixed and what read clean
---

## Which area did this hunt read?
- `includes/workspace/api_templates.php` (GET /workspace/templates, POST /workspace/channels/{id}/apply-template) and `includes/workspace/api_thread_close.php` (thread close and rename, approval close), their route rows in `includes/workspace/api.php` and `tests/workspace_thread_close_api_test.php`, `workspace_templates_test.php`.
- Compared with `ws_template_apply_check()` / `ws_template_apply()` (`templates.php`), `ws_thread_close_check()`, `ws_thread_rename_check()` (`threads.php`), `ws_approval_close_check()` (`approvals.php`) and the panel actions in `actions.php`.

## What did it fix?
- `POST /workspace/approvals/{id}/close` took back or closed a request in an earlier version of a cleared conversation ("Clear conversation"): the panel's action guard refuses Take back and Close there, the API did not, so an application settled a frozen request as withdrawn and wrote a line into the channel. The route now answers 422 with the panel's sentence before its dry run stops.

## What read clean?
- Templates: the list is the panel picker's (`ws_templates_list()`); apply checks channel kind and posting, archived template, then the shared `ws_template_apply_check()` as the owner before the dry-run stop; tasks the owner may not assign are made with nobody (`unassigned`); the pinned message is written with the application's `app_id` and left out of the person's message burst; the notes are the owner's own.
- Threads: close and rename run the shared checks before the dry-run stop; 403 / 422 match the route descriptions; the answer is read after the write (`ws_thread()` generation, uncached `ws_channel()`); `title` max length is counted in characters (`mb_strlen`).
- Approval close: closed 422, unreadable 404, a User-role owner who did not ask 403, as the card's `can_withdraw` / `can_close`.

## What was left?
- Nothing found outside the area's files.

Related: docs/memory/api/workspace-thread-approval-api.md, docs/memory/workspace/workspace-approval-decide-checks.md
