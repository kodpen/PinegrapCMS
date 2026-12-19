---
name: approvals-hunt
description: Bug hunt of Workspace approval requests (2026-12-19, #16624): a deadline past the column, Take back after the deadline, a deleted request message
---

## Which area did this hunt read?
- `includes/workspace/approvals.php` (ask, decide, close, settle, deadlines, reminders, waiting list, inbox lines), the card `assets/js/workspace_approvals.js`, the panel actions `ws_approval_create` / `_decide` / `_close`, `GET/POST /workspace/channels/{id}/approvals`, `…/approvals/{id}/decide` and `…/close` (2026-12-19, #16624). Guest links and agents were hunted before (`approval-guests-agents-hunt.md`).

## A deadline the table cannot keep?
- `ws_approvals.closes_at` is INT UNSIGNED. A date of 31.12.9999 in the form, or a big `closes_at` over the API, passed the checks; the insert failed after `ws_message_send()` had posted the request's message, so the channel got a bold title with no card and the asker read "The message could not be saved."
- Now `ws_approval_deadline_problem()` (pure) refuses a deadline past `WS_APPROVAL_CLOSES_LAST` (4294967295) with "The deadline is too far away.", before anything is written; the dry run meets it too.

## Take back or Close after the deadline?
- It settled the request as withdrawn, so a flow's approval box left on its withdrawn arrow (or failed) instead of expired, and the channel read "took back" for a request that had run out.
- Now `ws_approval_close_check()` refuses it as closed with `expired` true once `ws_approval_due()`; `ws_approval_close()` and `POST …/approvals/{id}/close` (not on a dry run) let it expire, as an answer after the deadline already did.
- The card offers no Approve, Reject, Take back, Close or "Send the link again" once the deadline came (`ws_approvals_map()` reads `ws_approval_due()`); the next sync's `ws_approvals_autoclose()` settles it.

## A request whose message is deleted?
- The request stayed open: nobody could answer it (the decide check refuses a deleted message), a flow box with no deadline waited for ever, agents stayed asked, and a deadline later posted "Expired without a decision" under the deleted message.
- Now `ws_message_delete()` calls `ws_approval_message_deleted()`, which settles an open request as withdrawn in the deleter's name ("took back" for the asker, "closed … without a decision" for staff), as Take back does. The flow box already read a request gone as withdrawn.

## What read clean?
- The rule (`ws_approval_outcome()`), the one-answer UPDATE, settle's closed-first UPDATE, the decide checks and the answer a flow box asks, the reminder claim, the waiting list's SQL, the inbox sentences, who may take back (the asker) and close (staff, role 2 or above).

## What was left?
- Requests whose message was deleted before this fix stay open until their deadline (or for ever without one); no clean-up was written.

Tests: `tests/approvals_hunt_test.php`.
