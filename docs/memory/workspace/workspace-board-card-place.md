---
name: workspace-board-card-place
description: A channel Board card keeps the place it is dropped at (BO1): ws_tasks.board_position, the order of a column, the first drop, the renumbering, ws_task_place, the keyboard and the phone's Move up/down
---

## What is stored?
- `ws_tasks.board_position` INT UNSIGNED, 0 = never placed by hand; one place for every reader of the channel (step 11.0.339, `upgrade_2026_11_0_ws_board_card_order()`). The same step adds `ws_task_assignees.position` for My Tasks' "Mine" (BO2); nothing writes it yet.
- Decision: `workflow/decisions-made-schema-78.md`. Ready check: `ws_board_place_ready()`.

## In which order does a column stand?
- `ws_board_place_order()`: the cards never placed first, in `ws_channel_board_compare()` order (priority, due date, newer), then the placed ones by place. Only "By status" (`ws_channel_board()`, answer `can_place`); By person, By date, By label and the List view keep the board's order.

## What does a drop write?
- `ws_task_place` (task_id, stage = the column's drop value, after / before = the cards it lands between, 0 none): the column through `ws_task_set_stage()` / `ws_task_set_status()`, then the places (`ws_board_place_writes()`, pure). A refused column writes nothing; the script reads the board again, so the card goes back.
- A column holding a card never placed is numbered whole in the order shown, 1024 apart (`WS_BOARD_PLACE_GAP`); a drop between two placed cards takes the middle number; no free number left, the column is numbered again. Only the dropped card's `updated_at` moves (the board's stamp).
- A move to another column by any other way (the task drawer, "Move to", a flow, the API) sets the place to 0: the card stands first there.

## How does the screen do it?
- `workspace_board_channel.js`: while a card is dragged it leaves the column and the place it would take opens at the pointer, the card's height, drawn as the column's drop place (`.ws-cb-slot ws-cb-place`); the column's own bottom slot is not drawn on such a board.
- Keyboard: Space picks a card up, Left/Right choose the column, Up/Down a place ("Place n of m"), Enter puts it down.
- At phone width the card's menu adds "Move up" / "Move down" (one place). Only on a task the reader may change.
- My Tasks' Board (a `mountSource()` board) keeps today's order until BO2.

## What does the API give?
- `GET /workspace/channels/{id}/board`: each card's `position` (0 never placed). No route writes it.
