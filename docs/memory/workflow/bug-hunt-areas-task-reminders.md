---
name: bug-hunt-areas-task-reminders
description: Bug hunt of Workspace task reminders (reminders.php, PR #13614): the three faults it fixed and what read clean
---

## What did the hunt of Workspace task reminders fix?
- A finished task's skipped reminder was kept as sent: reopening the task never reminded, and the drawer said "The reminder went on". Now every skip takes the reminder off and reopening re-arms it (`workspace/workspace-task-reminders.md`).
- A reminder skipped as too late, or with nobody to tell, also showed "The reminder went on": taken off the same way.
- "N days before" moved an hour across daylight saving: whole days now count in calendar days, on the server and in the drawer's preview.

## What read clean?
- The claim against double sending (tasks, meetings, the overdue mark), the one-hour grace after the due time, the per-recipient mail and its channel line, the overdue stretch and its date bound across DST, repeating copies (`ws_task_reminder_copy()`), the validation of time and lead, and who is told (computed at send time, so a change of assignees needs no re-arm). Tasks are never deleted, only finished.

## What was left open?
- The drawer's preview reckons in the browser's time zone, the server in the site's (`TIMEZONE`): a person in another zone sees the moment in their own clock. Not changed: which zone the drawer shows is a product question.
