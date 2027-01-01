---
name: colleague-away-hunt
description: Bug hunt of a colleague back from a three-week leave (2026-12-23, #19072): settled lines and held banners, a leave shortened, a second notice swallowed; what read clean and was left
---

## What happens to a line that asks for something once that is settled?
- `ws_inbox_settled($kinds, $column, $id, $user_ids)` (`includes/workspace/notify.php`) marks the people's unread lines of these kinds read, in the bell too; a read line's queued banner is dropped by the push queue.
- An approval that settles (`ws_approval_settle()`) reads `approval_requested` and `approval_reminder` for everybody asked, before `approval_decided` tells how it ended; an answer (`ws_approval_decide()`) reads the answerer's own.
- A task's line is not touched while the person sees the task: `task_overdue` reads "T-4 was overdue" once the task is finished, has a later date or none (`ws_task_is_late_now()`), and its held banner is not sent; nor is a finished task's reminder (`ws_push_outdated()`).
- Symptom: after three weeks away the bell and the phone asked for approvals settled long ago and called finished tasks overdue. Lines settled before the change stay unread until read: no upgrade pass.
- The request's own line then says how it ended (`settled` of `ws_approval_inbox_describe()`), and the bell treats it as `approval_decided`: no "Approve", not under "Asked of me".

## What does "Starting soon" say after the meeting?
- "This meeting is over: …" with its day and hour, no Join (`ws_inbox_describe()`); its held banner is not sent (`ws_push_outdated()`).

## Is a second notice about the same task told while the first is unread?
- Yes. `ws_notify()` takes the older unread line of a `task_reminder` or `task_overdue` away and writes a new one (`ws_notice_replaces_unread()`). Before, it folded the notice into the old line: no new line, no banner.

## When do held banners go after a leave is shortened?
- Within 15 minutes: `ws_push_held_look()` at the start of `pg_push_queue_run()` times them again (`quiet-hours.md`).

## What read clean or was tried and clean?
- `/away`, a leave's days on the board, the person card and the calendar address; the last day inclusive; a task's work spread past a leave; the stand-in chain; Today's counts and Waiting for you; the channel's catch-up line; a repeating task, whose next copy waits while the last is open; the acknowledgement reminders.

## What was left, as issues?
- Who may correct a leave and who is told: #19142. A timer left running: #19143. The warning that lists 21 days: #19144. What a stand-in and the person back are told: #19146. The "Away" plan moved on My calendar: #19147. A check-in waiting for somebody on leave: #19149.
- Without an issue: a closed poll's "asks you" line stays unread, since no other line tells its end.

Tests: `tests/workspace_back_from_leave_test.php`.

Related: docs/memory/workspace/gone-person-work.md, docs/memory/workspace/mail-away-hunt.md, docs/memory/workspace/quiet-hours-hunt.md, docs/memory/workspace/workspace-task-reminders.md
