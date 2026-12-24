---
name: shift-hand-over-hunt
description: Bug hunt of a team that works in shifts and hands its day over in the Workspace (2026-12-24): midnight, quiet hours, what stays open for the next shift; what was fixed, what read clean, what was left
---

## What does a call desk in three shifts meet when it hands its day over?
- The path: nine people on 06-14, 14-22 and 22-06 write what is open at 05:45, take tasks and customer mails over, read "tomorrow" on both sides of midnight, are told in their own quiet hours, vote in a poll that closes at midnight, and look back on Monday at what stayed open.
- The Workspace has no shift of its own: who works when is read from the working week, days off and leave (`working-calendar-hunt.md`), a person's quiet hours (`quiet-hours.md`) and their status (`person-status.md`).

## What was wrong and is fixed (PR #19350)?
- A task a colleague took over stayed "new" for the person it was taken from in their recap, the dashboard greeting and the API's day: the notice is kept, so the reader must still be assigned (`ws_task_news_from_sql()`).
- A message deleted for oneself was still counted in the recap, sent to its summary and quoted on Today: they add `ws_unread_hidden_sql()`.
- The recap counted an approval whose deadline went by: it reads `ws_approvals_waiting_from_sql()`.
- `/update` counted approvals past their deadline, of deleted messages and from before a clearing: same conditions as the open-items line.
- Today ended a 22:00-06:00 item at 23:59; it says 24:00, as the calendars do.
- `/remind today 05:00 …` after five answered "Reminder set" for an hour gone by; it is refused, as in /schedule (`ws_command_remind_gone_by()`).
- `/meeting tomorrow 22:00-06:00 Night` became a meeting at 09:00 with the hours in its title; the range is read as start and end.

## What read clean?
- Poll closing, call notices, the stand-in of somebody away, moving a plan, quiet hours delaying a push, scheduled messages, who the digest mail goes to.
- Over the change of the clock: a plan's repeats and reminders, `/schedule`, `/meeting`.

## What was not walked?
- Customer mails begun by somebody else, form requests, a repeating task's holder, a group named at 03:00, the lead's Monday view.

## Tests
- tests/workspace_recap_test.php, workspace_overview_test.php, workspace_status_test.php, workspace_channel_briefing_test.php, workspace_command_remind_recap_test.php, workspace_commands_test.php.
