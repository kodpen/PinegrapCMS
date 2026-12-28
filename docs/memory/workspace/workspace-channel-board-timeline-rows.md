---
name: workspace-channel-board-timeline-rows
description: A row of the Board tab's "Timeline" moved up or down changes the Board's order: which direction decides, where it lands, what a drop saves, the keys, who may; dates move sideways only
---

## What does a drag of a row do?
- The first pixels decide, until it ends (`dragWay()`): mostly up or down takes the row along and never changes a date, mostly sideways moves the dates (`workspace-channel-board-timeline-moving.md`) and never the order. A grip at a bar's end moves sideways only.
- The row is held by its bar, or with the mouse by its title in the left pane; a finger on the title scrolls the page.
- A 2 px line between the rows shows where it lands (`rowSpot()`). Near the top or bottom edge the page scrolls, with the Board's own code (`edgeStart()`, `workspace-board-held-card.md`).

## What does the drop save?
- `ws_task_place`, the save of a card dropped on the Board (`ctx.place()` is `place()` of `workspace_board_channel.js`): the row stands there at once, the saves go one after the other, a failed one puts the rows back as last read.
- Its neighbours are the column's cards, those without a date too (`dropBetween()`): directly under the row above it, else directly over the row below it. Where it stands already nothing is saved.
- Among another group's rows it takes that column. A column with no dated task is not drawn and a folded group takes nothing.

## Who may, and from the keyboard?
- As a card on the Board: `can_edit` of the task and `can_place` of the answer; for the others up and down does nothing.
- On a focused bar Space picks the row up, Up and Down choose the place, on into the next open group ("Place n of m" to the live region, n among the rows drawn), Enter or Space puts it down, Esc or leaving the bar puts it back. Left and Right move the dates, not while a row is held. Enter not on a held row opens the task. A key held down counts once, and Space does nothing while the dates are being saved (#22542).
- Under 768 px nothing changes: the list by week has no rows to move.

Tests: `tests/workspace_board_timeline_test.php`.

Related: docs/memory/workspace/workspace-board-card-place.md, docs/memory/workspace/workspace-channel-board-timeline.md
