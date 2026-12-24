---
name: workspace-task-fields-badges
description: How a board card, a list row and the task card message draw a task's fields "On the card" as badges: the row, how each type reads, long names and values, direction, the name a screen reader hears
---

## What draws the badges?
- `cardLine()` (`PGWsTaskFields.cardLine`, `workspace_task_fields.js`) draws `field_line` (`workspace-task-fields-card-parts.md`) as one row, `.ws-tf-badges`, a `.ws-tf-badge` a part; `taskCard()` places it under the labels and above the card's last line, on the channel's Board and My Tasks' Board.
- The row wraps and hides none, whatever the count. The board's share link shows none (owner 2026-12-06).

- A list row (My Tasks' List, the Board tab's List, the Tasks tab, a record's window) has the same badges after its label chips, from `PGWsMyTasks.parts.fields()`; the task card message has them from the server.

## How does a badge look?
- An outline with no fill, so it is told from a filled label chip, at the label chip's height, text size and corner (`--pg-radius-chip`). The field's name in quiet text, then the value in the card's ink.
- Text: 32 characters, then an ellipsis. Status: its choice's dot, then its name. Person: the 16 px face, then the first name; who left is "Former member", whole. Checkbox: a check, then the name. Number, money and date as the server wrote them.

## What when the name or the value is long?
- The value gives way first, down to 3em (`flex-shrink` 1000000 against the name's 1); a value of up to four characters (`.is-short`) keeps its width. Only then the name wraps inside the badge: it is never cut.
- Name and value have `dir="auto"`, so an Arabic value is cut at its own end on a left-to-right panel.

## What does a screen reader hear?
- "name: value" (`tf_named`), the whole value, "Ticked" for a checkbox: the badge is `role="img"` with that label, its title too. It is no button and takes no focus: a press on it opens the task.

## Why?
- Owner (2026-12-23, `workflow/decisions-made-workspace-91.md`): a badge a field, as on Trello. Before, one faint line cut the names.

## Where is it tested?
- `tests/workspace_task_field_badges_test.php` (the row drawn in Node, the CSS rules).

Related: docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-channel-board-look.md
