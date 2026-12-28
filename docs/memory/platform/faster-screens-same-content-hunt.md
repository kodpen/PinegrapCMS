---
name: faster-screens-same-content-hunt
description: Hunt (2026-12-28) of the screens made faster on 21-22 December 2026 (settings pane, My Notes, Data tables, Incoming e-mail, the logs, cron starts): do they still show, count, order and save the same?
---

## Which screens were read?
- Site Settings and its later parts, the start wait of cron runs, My Notes, Data tables, Incoming e-mail, Site Log with the error logs mixed in, Performance Log, the hourly database answer time. By reading each change's before and after and the readers of every changed function; no sandbox run.

## What was fixed (#22651)?
- With `JOB_TIME_LIMIT` set, the start wait of `job.php` was not counted in the limit, so a pass ran past it and was killed with its place and lock (`cron-start-wait.md`).
- A short `JOB_TIME_LIMIT` could be shorter than the start wait: no run reached the job (`cron-start-wait.md`).

## What read clean, and why?
- Site Settings: the parts loaded later hold no field of the form that is saved; the gate is asked again for each part; a part that fails offers "Try again".
- My Notes and references in messages: the read-ahead of channels has no cap, an id met twice is read once, a channel that is gone or closed to the reader stays hidden, an empty list asks nothing.
- Data tables: the choices of a link column loaded later have no row limit, so the row's present link is always among them; a link to a table closed to the reader has no field to send.
- Site Log with error logs: rows with equal times keep one order across "Load more" (`log_id` breaks the tie, entries of files come after the table's), the count follows search and type filter.
- Incoming e-mail: rows are held only after the screen's gate; the transports in the filter are now in mailbox order, not a fault.
- Performance Log: sums, averages and the order of ties are as before.
- Database answer time: the record file holds only medians, no text, so no language or person is mixed.

## What is left?
- Error log files that rotate between two "Load more" steps renumber their entries, so one can be shown twice or missed; "Refresh" gives the right list. Rare, left.
