---
name: board-card-order-hunt
description: A bug hunt of the Board's hand order on a channel's Board and under Mine on My Tasks (#17514): what was fixed, what read clean, what was left
---

## What did the hunt read?
- `includes/workspace/board_place.php`, the board parts of `channel_board.php`, `channel_stages.php`, `tasks.php`, `workspace_board_channel.js`, `workspace_my_tasks_board.js`, the `ws_task_place` action.
- On a sandbox at 1440 and 390 px, light and dark: both Boards with five cards in a column, the longest title, hidden finished tasks, slow and failed answers, two requests at once on 360 cards.

## What did it fix?
- Two first drops in one column at once each numbered it whole: a mixed order and equal numbers. The places are now written under a lock (`workspace-board-card-place.md`).
- A second drop before the first answer was compared with the old order: a card dragged back at once was not saved.
- A reading that came while a card was picked up drew the board anew: the next Enter opened the task. It now waits.
- With the connection gone, a refused card stayed where it was dropped.
- On a phone the board jumped back to its first column after "Move up", "Move down" and any new reading; `draw()` keeps the sideways scroll.
- A task moved to another channel, and the cards of a deleted column, kept the old column's number and stood at a chance place.
- A card moved to a "Done" that showed none went under every task finished earlier and numbered them all.
- "2 finished earlier" in "Done" wore `.ws-cb-more`, the class of the round "⋯" buttons, and lay over the column beside it. Text buttons never take that class.
- Tests: `tests/workspace_board_card_order_hunt_test.php`.

## What read clean?
- A drop at the card's own place (nothing written), cards sharing a number, a neighbour gone or deleted meanwhile, a reader without the right to change the task, a person taken off it, "Move up" / "Move down" left out at the ends, Escape, "Given by me" (the status alone), sub-tasks (ordered as any card).

## What was left?
- Two moves in one second, with another reader's reading between them, leave that reader the first order until the next change: the board's stamp counts in seconds.
- A tablet wider than 767 px shows no "Move up" / "Move down"; it drags, or uses the keyboard.

Related: docs/memory/workspace/workspace-board-card-place.md, docs/memory/workspace/board-view-hunt.md
