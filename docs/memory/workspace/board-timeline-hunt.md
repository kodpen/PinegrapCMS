---
name: board-timeline-hunt
description: A bug hunt of the Board tab's "Timeline" and of moving a task on it (dates and rows, by pointer, touch and keys), #22542: eight faults fixed, what read clean, what was left
---

## What did the hunt read?
- `assets/js/workspace_board_timeline.js`, the holding and dropping of a card in `workspace_board_channel.js`, `includes/workspace/channel_board.php`, the actions `ws_task_place`, `ws_task_move`, `ws_task_save`.

## What was fixed (#22542)?
- A live update while a bar's dates were in hand drew the board again and dropped the drag, or the days chosen with the keys: the board now waits (`ctx.still()`), as for a card.
- A drawing while a move was being saved showed the old dates, and the next move was counted from them, so a day nobody chose was saved: `state.saving` keeps the days on their way (`savingRow()`).
- A second finger on a held bar moved its day to that finger's place and saved it: only the pointer that took the bar counts.
- Esc during a drag, then letting the button go, opened the task (`noClick()`).
- A bar moved by the keys took the focus back at a later reading, from the search or another field (`focusAfter()`).
- A group's fold, "No date", "Show more", a task's line and the head's buttons lost the focus when drawn again (`part()`, `refocus()`).
- Space held a moment too long picked a row up and put it down; Space during a save opened the task; Enter held after a drop opened it.
- A bar was rose with "Starts before T-n ends" though T-n was done: a finished task has ended (`startsBefore()`).

## What read clean?
- Each end past the other, a due hour, a lone start or due date, a task years long, a late one; a refused save (back to its days, with the reason), also after a new drawing; a row by touch and by keys; 390 px (the list by week, no bars) and the dark theme.
- The place between hidden rows (`dropBetween()`, `ws_board_place*`).
- A channel in the archive: who may change the task still moves it, as `workspace-task-channel-change.md` says.
- The week starting on Monday and the two years either side are as written; the panel's page is never `dir="rtl"`.

## What was left?
- On a phone a week of another year is headed without its year ("27 Dec – 2 Jan" for a task due a year later): issue #22562.
- The Board tab's today is the site's day, My Tasks' the reader's (`ws_task_reader_today()`): issue #22563.
- A bar held at the left or right edge does not scroll the days; the pill still tells the day that is saved.
- Not tried in a browser: a guest, more than 500 tasks, two people at once on two machines (a live update was made to arrive instead), a screen reader itself (its words were read in the live region).

Related: docs/memory/workspace/workspace-channel-board-timeline-moving.md, docs/memory/workspace/workspace-channel-board-timeline-rows.md
