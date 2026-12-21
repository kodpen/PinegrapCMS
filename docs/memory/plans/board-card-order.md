---
name: board-card-order
description: Plan (owner 2026-12-21): a Board card keeps the place it is dropped at, shared on a channel's Board and each person's own under Mine on My Tasks; two columns; steps BO1-BO2
priority: 7
---

## What is asked?
- Owner (2026-12-21, `workflow/decisions-made-schema-78.md`): a card cannot be put between two others, and nothing shows where it will sit.
- Today: every Board orders a column's cards itself (`ws_channel_board_compare()`: priority, due date, newer); a drag changes the column alone.

## Which steps?
Each waits for the one before it; BO1 waits for issue #17353, which changes the same Board (the drop target over the whole column, the place that opens for the card).

- BO1 (M) The two columns and a channel's Board in hand order.

- BO2 (M) My Tasks: "Mine" in the person's own order.

## What does BO1 change? (schema, screen)
- One migration step of 2026.11.0, `install_add_column()` twice: `ws_tasks.board_position` and `ws_task_assignees.position`, both INT UNSIGNED NOT NULL DEFAULT 0, no index. Rerun twice on a dev database.
- A channel's Board: a card dropped between two cards, above the first or under the last stays there. While it is dragged the place it will take opens at the pointer, the card's size.
- Order of a column: the cards never placed (0) first, in today's order; then the placed ones by `board_position`. The first hand drop in a column places all its cards in the order shown, spaced; a drop between two takes a free number; with none left the column is renumbered.
- A drop into another column writes the column (as today) and the place in one save; a refusal puts the card back. The keyboard moves a card up and down in its column with the arrows, as it moves it across. A phone: the card's menu gains "Move up" and "Move down".
- Only on a task the reader may change. A card made, duplicated or moved by a flow or the API starts at 0. The board read of the API gives `position`; no route writes it in this step.
- Kept: "By label" and the other groupings order as today and take no drop between cards; the List view's order.
- Tests: the order of a column, the first drop, a drop between, the renumbering, a refusal. Opens a channel's Board on a sandbox, light and dark, desktop and phone, and fills "Screen check". About 700 lines.

## What does BO2 change? (screen)
- My Tasks' Board under "Mine": the same drop between cards, written to the reader's own `ws_task_assignees.position`; the same order rule (never placed first, then by place). Nobody else's board changes.
- Given by me, My departments, Everyone: today's order; a drag changes the status alone, and the place that opens is where that order puts the card.
- A task the reader is taken off loses its row and with it the place. About 400 lines.

## What is not built?
- A person's own order of other people's tasks; an order of the List view; writing a place over the API.

## Close-out
- The architect deletes this file and moves what lasts to `workspace/workspace-my-tasks-board.md` and the channel Board's memory.
