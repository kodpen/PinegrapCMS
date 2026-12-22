---
name: workspace-task-reminders
description: Task reminders, overdue and meeting notices (reminders.php): who is told, the per-recipient mail and its channel line, claims against double sending, time zone and DST
---

## Who is told about a task's reminder or its going overdue?
- `ws_task_notice_user_ids()`: the people on the task who are still on the team, else its creator. Both always see the task (`ws_can_see_task()`), so no further access check is needed.
- The inbox line (`task_reminder`, `task_overdue`) is filtered again when it is read or pushed (`ws_inbox_row_visible()`).

## What does the reminder e-mail name?
- The task, its number, the due day (and time when it has one), a high/urgent priority and the task link.
- The channel line `Channel: #name` only for a recipient who may read the channel: the mail is built per person (`ws_task_reminder_mail($task, $channel_name)`). A person on a task in a private channel they are not in sees the task but not the channel, like the task drawer (`ws_task_detail()` hides it too).
- Symptom fixed: before, one mail for all named the private channel to every person on the task. Test: `tests/workspace_task_reminder_mail_test.php`.

## Can two job runs send the same reminder twice?
- No. Tasks and meetings are claimed with `UPDATE … SET reminded_at = now WHERE … AND reminded_at = 0` and only a run with one affected row sends. The overdue run claims its stretch by moving the `cron_runs` mark; people hear 2 days back, events 30.

## In which time zone are the moments?
- The site's (`TIMEZONE`, set in `init.php`); there is no per-person zone. Due moments are `strtotime()` of local date and time, so a DST change moves nothing.
- The overdue run's lower date bound `date('Y-m-d', $from - 86400)` stays right across DST: a local day is 23 to 25 hours, so 24 hours back never skips the day before, and the exact window `(from, now]` is checked per task.

## Is there a snooze?
- No. A changed date, time or lead time re-arms the reminder (`ws_task_reminder_sync()`); a repeating task's copy takes the newest copy's time, and its reminder when the series says so (`remind_each`).
- A cleared due date clears it: `workspace-task-due-clears-reminder.md`.

## Does a reminder at the due time, or one reached late, still go?
- Yes. A claimed reminder goes while the task is open and the run is at most `WS_TASK_REMIND_LATE` (one hour) past the due moment (`ws_task_reminder_still_worth_sending()`); later it is skipped, as the overdue notice has spoken.
- "At the due time" (`remind_minutes` 0) and every customer-card **Remind me** (its follow-up task reminds at the due time) rely on this.
- Symptom fixed (#9832, PR #9835): the run skipped every task whose due moment had come, so a reminder at the due time never went and one reached a minute late was dropped. Test: `tests/workspace_task_reminder_send_test.php`.

## What happens to a claimed reminder that is not sent?
- It is taken off (`remind_at` and `reminded_at` back to 0, `ws_task_reminder_skip_disarms()`): the task was finished, the run came more than an hour after the due time, or nobody was left to tell. The drawer then never says "The reminder went on" for a mail that never went.
- A finished task opened again (`ws_task_set_status()` to an open status) calls `ws_task_reminder_sync()`, so its reminder goes at its time, or within minutes when that time has passed but the task is not yet due.
- Symptom fixed (PR #13614): a task done before its reminder and reopened was never reminded, and its drawer said the reminder went. Test: `tests/workspace_task_reminder_rearm_test.php`.

## When does "1 day before" go across a daylight saving change?
- At the same clock time on the earlier day: a lead of whole days is counted in calendar days (`strtotime('-N days')`), minutes and hours in elapsed time. The drawer's preview in `workspace.js` counts the same way.
- Symptom fixed (PR #13614): on a site with daylight saving, "1 day before" a task due the day the clocks change went an hour early or late. Test: `tests/workspace_task_reminder_dst_test.php`.
