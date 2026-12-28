---
name: reader-other-time-zone-hunt
description: Bug hunt of a colleague in another time zone than the site in the Workspace (2026-12-28): which day is the site's and which the reader's, what was fixed, what read clean, what was left
---

## Which day is the site's and which the reader's?
- A due day, a plan item, a booking, an order's day, a shift: a day on the site's calendar, stored as it was chosen; no zone moves it.
- "Today", "overdue", "tomorrow" and "this week" of a task, said to one person: compared with that person's day, `ws_task_reader_today()`, as My Tasks does.
