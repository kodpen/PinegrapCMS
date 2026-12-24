---
name: workspace-task-fields-badges
description: How a board card, a list row and the task card message draw a task's fields "On the card" as badges: the row, how each type reads, long names and values, direction, the name a screen reader hears
---

## What draws the badges?
- `cardLine()` (`PGWsTaskFields.cardLine`, `workspace_task_fields.js`) draws `field_line` (`workspace-task-fields-card-parts.md`) as one row, `.ws-tf-badges`, a `.ws-tf-badge` a part; `taskCard()` places it under the labels and above the card's last line, on the channel's Board and My Tasks' Board.
- The row wraps and hides none, whatever the count. The board's share link shows none (owner 2026-12-06).

- A list row: `PGWsMyTasks.parts.fields()` (null for none) hands the same parts to `cardLine()`. `taskRows()` puts them behind the label chips on one line that wraps (`.ws-row-labels`, both boxes `display: contents`); My Tasks' `row()` under the title's line, where the labels are dots and a badge would take the title's room, with a person's letters for their photo, as that line's faces.
- The task card message: `ws_task_field_badges_html()` (`task_fields.php`), called by `ws_task_card_html()` after the label chips. It is `cardLine()` in PHP: a change of one is a change of both, and a test compares them type by type.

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

## Where does the message's card show them, and to whom?
- Wherever the card is drawn: the conversation, older pages, a discussion, the print page of the export (its own small rules). Search, pins, notices, mail and the guest page name the task in text, without fields; the Markdown export writes its own line.
- A reader `ws_can_see_task()` refuses gets the number alone, before a field is read.

## When does a drawn message change?
- As its label chips: a value changed, or the task moved, touches the task, so the next look (`ws_sync`) draws the card again. A field renamed, deleted or taken off the card, or a choice renamed, stamps the card messages instead (`workspace-task-fields-follow.md`).

## Where is it tested?
- `tests/workspace_task_field_badges_test.php` (both drawings, the CSS rules), `tests/workspace_task_row_parts_test.php` (the part).

Related: docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-channel-board-look.md
