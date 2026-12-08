---
name: bug-hunt-areas-followups
description: Bug hunt of Workspace follow-ups (includes/workspace/followups.php, 2026-12-08): a record tag without an id refused, the open follow-up found again in another channel; what was read clean
---

## What was read?
- `includes/workspace/followups.php` whole, `tests/workspace_followup_test.php`; read only: the parts of `tasks.php` (create, validate, ref tokens) and `reminders.php` (time, minutes, due moment, reminder sync and recipients) it calls; its callers in `erp/alerts.php`, `erp/notify.php`, `fn/content_review.php`, `fn/feedback_followup.php`, `fn/prototype_comments.php`, the panel action, the API route, the customer card and the Hot Contacts dialog.

## What was fixed?
- A record tag with id 0 (`<#contact:0>` or type/id with no id) passed `ws_followup_task_data()`, but `ws_refs_store()` never keeps it: the task carried no record and a job asking for one open follow-up could not find it again. Now refused like no record ("A follow-up needs the record it is about.").
- Quote expiry (a quote announced again when its date moves) and overdue receivables open the follow-up on the most recently active channel about the account they may post in, else privately.
- The open follow-up was looked for in that one place only, so another channel becoming more active, or the person losing the right to post, opened a second task and a second reminder. `ws_followup_task_find_where()` (pure, tested) now looks in the channel asked for (even when it was dropped) or for a task with one of the same people on it, wherever it is.

## What was read clean?
- The reminder check (a task already due refused, a passed reminder moment goes at once), dates and times, the opener as the only person of a channel-less follow-up, the channel dropped for one the person cannot post in, the dry run, the default title naming the channel not the customer, the Hot Contacts contact-group check.

## What was left?
- A follow-up opened in a discussion is stored on its parent channel (`ws_task_validate()`); no caller passes a discussion, so the lookup's channel was left as asked.
