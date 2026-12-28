---
name: workspace-board-card-place
description: A Board card keeps the place it is dropped at, on a channel's Board and under Mine on My Tasks: order, first drop, renumbering, ws_task_place, the lock, what is not built
---

## What is stored?
- `ws_tasks.board_position` INT UNSIGNED, 0 = never placed by hand; one place for every reader of the channel (step 11.0.339). And `ws_task_assignees.position`, a person's own place under My Tasks' "Mine" (`ws_board_mine_ready()`).
- Decision: `workflow/decisions-made-schema-78.md`. Ready check: `ws_board_place_ready()`.

## In which order does a column stand?
- `ws_board_place_order()`: the cards never placed first, in `ws_channel_board_compare()` order (priority, due date, newer), then the placed ones by place. Only "By status" (`ws_channel_board()`, answer `can_place`); By person, By date, By label and the List view keep the board's order.

## What does a drop write?
- `ws_task_place` (task_id, stage = the column's drop value, after / before = the cards it lands between, 0 none): the column through `ws_task_set_stage()` / `ws_task_set_status()`, then the places (`ws_board_place_writes()`, pure). A refused column writes nothing.
- A column holding a card never placed is numbered whole in the order shown, 1024 apart (`WS_BOARD_PLACE_GAP`); a drop between two placed cards takes the middle number; no free number left, the column is numbered again. Only the dropped card's `updated_at` moves.
- The places are read and written under a named lock, a channel's or a person's (`ws_board_place_lock()`), in one statement for five hundred cards; a card somebody moved on meanwhile gets no place (`ws_board_place_drop_writes()`).
- A move to another column by any other way (the task drawer, "Move to", a flow, the API), to another channel, or with its deleted column sets the place to 0: the card stands first there. A new, duplicated or imported task starts at 0; one restored from "Deleted tasks" keeps its number.

## How does the screen do it?
- `workspace_board_channel.js`: while a card is dragged it leaves the column and the place it would take opens at the pointer, the card's height (`.ws-cb-place`; [[workspace-board-held-card]]).
- The card stands at its place at once, before the answer; the saves go one after the other, a failed one puts the cards back as last read (`asRead()`), and a new reading waits while a card is in hand (`released()`).
- Keyboard: Space picks a card up, Left/Right choose the column, Up/Down a place ("Place n of m"), Enter puts it down.
- At phone width the card's menu adds "Move up" / "Move down". Only on a task the reader may change.

## How does My Tasks' "Mine" keep a person's own order?
- The same order, drop, keyboard and "Move up" / "Move down". `ws_task_place` with `mine` = 1 runs `ws_board_mine()`: the status through `ws_task_set_status()`, then the places of the reader's own `ws_task_assignees` rows. Nobody else's order changes.
- Refused when the reader is not on the task any more. Taken off a task, a person loses the place; put on it again, it starts at 0.
- A task whose status changes, by anyone and any way, goes back to 0 for everyone on it (`ws_task_set_status()`).

## What do the other views of My Tasks do?
- "Given by me", "My departments", "Everyone" keep the board's order: `ws_tasks_status_board()` answers `ranked`, each card a `rank`, and the place that opens over another column is where that order puts the card. A drag changes the status alone.

## What if the board hides some of the column's cards?
- A drop goes under the card the reader saw above it, else over the one below. In a column that shows none while some are hidden (tasks finished earlier, a filter), it keeps no place and stands first, so the hidden ones are not numbered.

## What does the API give?
- `GET /workspace/channels/{id}/board`: each card's `position` (0 never placed). No route writes it.

## What is not built?
- A person's own order of other people's tasks, an order of the List view, writing a place over the API.

Related: docs/memory/workspace/board-card-order-hunt.md
