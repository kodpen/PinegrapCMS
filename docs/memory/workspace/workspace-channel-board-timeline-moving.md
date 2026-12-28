---
name: workspace-channel-board-timeline-moving
description: Moving a task on the Board tab's "Timeline" (BD14), #13884: a bar, an end or a diamond by pointer and keys, who may, through ws_task_move and ws_task_save
---

## How is a bar moved, and by whom?
- Only who may change the task (`can_edit` of the card, `ws_can_edit_task()`; `mayMove()`): its bar and diamond get `is-movable`, the "grab" pointer and a grip 5 px from each end of a bar 24 px or wider ("ew-resize"); a narrower bar is moved whole (#14402). The others keep the lift and the card, the default pointer, no grip, and Enter alone.
- Dragging the body mostly sideways moves both dates by whole days (`snapDays()`, `moved()`); a grip moves that end, which never passes the other (the bar stays a day long); a diamond moves whole. A dashed outline stays at the old place, a pill under the bar reads the days ("Due 30 Nov", "Starts 24 Nov"). Esc puts it back and letting go then opens nothing; a second finger changes nothing; a click without 4 px of movement still opens the drawer.
- Keys on a focused bar (Tab reaches each): Left and Right a day, Shift the due date, Alt the start date; saved 0.9 s after the last key, on blur, or at once with Enter, which also opens the drawer; Esc puts it back. The pill's words go to a polite live region; the bar keeps the focus after the board is read again (`state.focusId`), unless the reader went on elsewhere (`focusAfter()`).
- While a move is being saved the bar takes no other move (`busy()` in `steer()`): one counted from the old dates overwrote it (#14402). `state.saving` keeps it so over a new drawing, with the days on their way (#22542).
- While days are in hand, by pointer or keys, a live update waits (`ctx.still()`, `released()`).
- The save (`moveRequest()`): the body or a lone due date through `ws_task_move` (`ws_task_move_dates()` moves the start the same days; the newest copy of a repeating task asks `askSeries()` first); an end or a lone start date through `ws_task_save` (`ws_task_move` would clear a lone start). Both through the kit's `moveTask()`, with its clash question; its sixth argument `onOff` puts the bar back when nothing was saved. No new route, table or column.
- Nothing changes under 768 px: the phone list has no bars.

## What tests it?
- `tests/workspace_board_timeline_test.php`: in Node the day snap, the moved days, an end not passing the other, the keys, the may-move check, the save of each kind of move; the board's wiring to `moveTask()` and the words.

Related: docs/memory/workspace/workspace-channel-board-timeline-rows.md, docs/memory/workspace/workspace-channel-board-timeline.md, docs/memory/workspace/workspace-task-zero-dates.md, docs/memory/workspace/workspace-board-depth-timeline-drawing.md
