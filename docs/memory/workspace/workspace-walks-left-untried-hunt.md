---
name: workspace-walks-left-untried-hunt
description: The lines the Workspace hunts of 12 to 25 December left untried, walked with two people on a sandbox (2026-12-28): eight faults at the seams, what was struck out, what is still untried (#22971)
---

## What was looked at?
- The "What was left", "not walked" and "read only" lines of the Workspace hunts that landed from 12 to 25 December 2026, without the ones a later PR, issue or hunt file settled.
- Walked first: two people on one thing at once, and a screen drawn before a colleague's change. A sandbox, three people, in Istanbul and Tokyo.

## What was fixed?
- The task page, "Add to the plan" and Channel settings put back what a colleague had changed since they opened; a task finished by two at once was told twice (`workspace-window-left-open.md`).
- A tick or "Make a task" on an old drawing of a checklist reached another line (`workspace-checklist-to-task.md`).
- "Bring to a channel" by two at once made every task twice, and brought other rows than the ticked ones after an edit (`meeting-start-to-end-hunt.md`).
- Test connection wrote the mailbox's settings back as they were before the test, over a rule saved meanwhile (`mail-box-moved-hunt.md`).
- A customer read "Waiting for your answer" while the answer still waited for its time (`support-requests-hunt.md`).

## What read clean?
- Two people opening a new meeting's note: each has their own, by design.
- Hours to an invoice, an approval decided by two at once, a vote as the poll closes, a repeat's next copy, "Send now" against the job.

## What was left?
- Two rules of one mailbox saved within the same milliseconds: the later one may drop the earlier. Read, not tried.
- A failed write of a saved reply says its shortcut is taken (`saved_replies.php`). Read.
- Test connection was tried with stand-ins, not with a mail server that answers slowly.
- Still untried: a found file that lies in the Recycle Bin, a task field whose save passed and whose next read failed, a scheduled message or a poll of a channel archived meanwhile, a personal plan's window left open.

Tests: the ones the named files list, `workspace_checklist_item_now_test.php`, `workspace_mail_test_keeps_settings_test.php`, `support_request_told_test.php`.
