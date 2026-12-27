---
name: decisions-made-workspace-95
description: Decisions made, workspace part 95 (2026-12-28): on the Board tab's Timeline the rows follow the Board's hand order, and a row moved up or down changes that order or the column
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-94.md`.

## What does a row moved up or down do on the Timeline? (owner, 2026-12-28, agent channel poll 610, message 11345)
- Why asked: the owner, in the architect's window with two pictures of a channel's board: "cartlar yukarı aşarı kaydırılmıyor zaman cizelgesinde". The Timeline ordered a group's rows by start day, then due day (`rows()`), and a bar moved sideways only (`workspace/workspace-channel-board-timeline-moving.md`); a hand order was kept on the Board alone (`workspace/workspace-board-card-place.md`).
- Asked with three ways. Owner: "Panodaki sırayı izlesin".
- Not chosen: "Tarih sırası kalsın, sütun değişsin" (rows stay by start day, a move up or down only takes the task to another column); "Olduğu gibi kalsın" (no move up or down; order and column are changed on the Board).
- Decided: the rows of a group stand in the Board's order of that column. A row moved up or down changes the Board's order too; dropped among another column's rows the task goes to that column. Moving a bar sideways changes the dates as before.

## What does it change for running sites?
- Nothing stored changes: no table, column or setting. The place is `ws_tasks.board_position`, written by `ws_task_place` as a Board drop writes it.
- A channel's Timeline shows the same tasks in another order: a column nobody ordered by hand stands by priority, due date, newer (`ws_board_place_order()`), no longer by start day. "Board", "List" and the phone list by week stay as they are.

## What are the architect's readings, not his words?
- One move does one thing, and the direction of the first pixels decides: mostly up or down takes the row and never changes a date; mostly sideways is the date move and never changes the order. A grip at a bar's end moves sideways only.
- The drop sends the cards it lands between as the column knows them, tasks without a date included, so the task stands directly under the row above it on the Board too.
- A column with no dated task is not drawn and takes no drop; a task is taken there on the Board.
- Who may: as a Board drop (the card's `can_edit`, the answer's `can_place`). Keys as a Board card: Space picks the row up, Up and Down choose the place, Enter puts it down, Esc puts it back; Left and Right keep moving the dates.
- While a row is held near the top or bottom edge the view scrolls by itself, as the Board does once issue #22328 is mended.
- Under 768 px nothing changes: the phone list has no bars.
- One step and one PR, started after the mend of #22328 has landed; it does not hold the release 2026.11.0.

## What was the fault beside it?
- On the Board a held card did not scroll the view, and an empty column took a drop only near its heading: a fault, not a decision (issue #22328).

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-channel-board-timeline.md, docs/memory/workspace/workspace-channel-board-timeline-moving.md, docs/memory/workspace/workspace-board-card-place.md
