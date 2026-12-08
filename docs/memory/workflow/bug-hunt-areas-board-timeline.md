---
name: bug-hunt-areas-board-timeline
description: Bug hunt of the Board tab's "Timeline" view (2026-12-08, #14402): four faults fixed (a second move, short bars, the empty view's fold, a same-day span), what read clean, what is left
---

## Which area was it?
- `assets/js/workspace_board_timeline.js` (rows, bars, scales, "No date", the phone list, moving a bar) and the PHP that feeds it (`ws_channel_board()` by status, `ws_channel_board_with_links()`, `ws_task_move`, `ws_task_save`), with `tests/workspace_board_timeline_test.php`. Opened on a sandbox at 1440 and 390 px, light and dark, on all three scales.

## What was fixed?
- A move pressed or dragged while the last one was being saved counted from the dates drawn before it: Right three times, a pause, Right again left the task one day on, not four. `steer()` now takes no move while its save is out (`busy`).
- A bar kept 16 px side padding with no title inside, so a bar under 32 px (a day or two on "Quarter", a day on "Month") was drawn 32 px wide, over the next days and under its title. The padding is now only on `.has-title`; a bar under 24 px gets no grips and is moved whole.
- The empty view always drew "No date" open, so its fold toggled nothing there. `noDateShown()`: open at first in the empty view, then as its fold left it.
- A task starting the day it is due read "16 Dec – 16 Dec" in its bar's name, card, pill and phone row; `daysText()` now reads "Due 16 Dec".

## What was read and found clean?
- The pure parts (spans, boxes, rows, too early, weeks, range, arrows, snap, moved days, keys, the save of each kind of move) and the PHP: `ws_task_save` changes only the date it is sent, `ws_task_move_dates()` keeps the length, a zero date is no date, a start never passes the due date on the server.
- Esc during a drag puts the bar back and the release opens no drawer (Chromium); scale change, Today, month pinning, fold rows, the phone list by week.

## What is left?
- The channel's regular look reloads the board when the stamp moves; it waits for a card drag on "Board" (`board.drag`) but not for a bar moved on the Timeline, whose drag is then lost. The fix is in `workspace_board_channel.js`, outside this hunt.

Related: docs/memory/workspace/workspace-channel-board-timeline.md, docs/memory/workspace/workspace-channel-board-timeline-moving.md
