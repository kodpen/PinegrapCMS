---
name: reader-other-time-zone-hunt
description: Which day is the site's and which the reader's in the Workspace, and the bug hunt of a colleague in another time zone than the site (2026-12-28, #22625): what was fixed, read clean and left
---

## Which day is the site's and which the reader's?
- The site's: a due day, a plan item, a booking, an order's day, a shift. Stored as chosen; no zone moves it.
- The reader's: "Today", "overdue", "tomorrow" of a task said to one person (`ws_task_reader_today()`), and the day they type or pick for one.
- The site's: every moment the site acts at or a clock time is typed for: a reminder at 09:00, the overdue notice, `/remind`, `/schedule`, `/plan`, `/away`, an agent's wake; message times and the "Today" between messages.
- The site's: My calendar whole (its today, now-line and events stand on one clock), the team plan, the timeline. Today's calendar card too: it names its date when the reader is on another day (`calendar_date`).
- The site's: API answers, guests, cron, the words an assistant gets about today.
- The person's: quiet hours, a status's end, mail "remind me" and "send later".

## Which function says it?
- `ws_task_reader_today()`: the signed-in person's day; the site's without a zone, for a key and in cron.
- `ws_task_today_of($user_id)`: anyone's day. A bell line or push is written in a colleague's request, so the signed-in day would be wrong there.
- `ws_task_reader_hour()`: the hour for a greeting.
- A channel's Board tab takes the day as an option (`workspace-channel-board-today.md`).
- `ws_task_brief_reader($task)`: a task answered to a panel. Plain `ws_task_brief()` reads the site's day unless the row holds `_ws_today`.
- Script: `CFG.today` is the site's, `CFG.reader_today` the reader's; both follow the clock on a page left open.

## What did #22625 fix?
- Late tasks in the line above Messages and on the dashboard were counted by the site's day, unlike My Tasks.
- "today" typed in /task, /postpone, a checklist item, a sub-task and a meeting's action stored the site's day; the list after /task named it too (`task_dates` beside `dates`).
- The drawer, its sub-tasks, the card in a channel, the answer after a move, a label or a status, and a follow-up's day said another word than the list.
- The bell said "Due: Tomorrow" of a task due today for its reader.
- Today's date and greeting were the site's ("Good night" in the morning).
- The date picker's "Today" was the computer's day; it wrote a day the list called overdue.

## What read clean?
- `guests.php`, `mail_later.php`, `mail_remind.php`, `person_status_brief.php`, `task_time.php`, `agent_wake.php`, `ws_recap_person()`.
- A person with no zone, or an old or unknown name: `pg_timezone_object()` never throws.

## What was left?
- "is overdue — Due: …" in the bell keeps the site's day: the task went overdue by the site's clock, and "overdue — Due: Today" would contradict itself.
- A mentioned task's hover text (`ws_refs_resolve()`) names the site's day: its many callers serve guests, keys and assistants too, so it is an issue of its own.
