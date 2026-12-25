---
name: decisions-made-workspace-91
description: Decisions made, workspace part 91 (2026-12-23): task fields marked "On the card" show on every card and row of the task with no limit of two, as badges; a channel keeps up to 50 fields
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-90.md`.

## How many fields does a card show, and where? (owner, 2026-12-23, agent channel message 6411)
- Owner, with a picture of My Tasks' Board and the window "Task fields" refusing a third switch: "kartta istediğin kadar alan olabilir buna engel mantıksız. alanlar cartta görünmüyor sadece görev panelinde görünüyor", and "trello panosuna benzeyecek sözü verildi ama olan bu".
- So: every field marked "On the card" shows on the card. The limit of two and the refusal `card_full` go.
- It changes `decisions-made-workspace-62.md` (2026-12-06: "two of them on the card", the drawing's board C) and the line "two on the Board card" of `decisions-made-workspace-89.md`.
- No poll: his words name the change.

## How many fields may a channel keep? (owner, 2026-12-23, agent channel poll 403, message 6414)
- Why asked: with no limit on the card, ten fields a channel was the limit left, and he had not been asked that number.
- Owner: "50 olsun". Not chosen: no limit; ten as before. Fifty is also Trello's limit of fields a board.

## What are the architect's readings, not his words?
- "The card" is every place the task is drawn as a card or a row: the channel's Board, My Tasks' Board, the list lines and the task card message. Found on a sandbox the same day: only the channel's Board drew them, as one faint line, while the window offered "On the card" from a task on My Tasks, where no card showed a field.
- "Like Trello": a badge a field on the card's front, name and value, none hidden; a field with no value draws nothing. A new field starts "On the card", at every door; a field a site holds keeps its switch.
- What stays: the board's share link shows no field's value (owner 2026-12-06); the seven types and the type chosen once; the Timeline, the Planning Board and the calendar draw none.
- From the critic's reading of the same screens (message 6421), added by the architect: the Board's filters take a field, a Trello import keeps custom fields, and a column takes a new task from a line at its foot (title, Enter, the next title) in place of the button that opened "New task" each time.
- Built: `workspace/workspace-task-fields-card-parts.md`, `workspace-task-fields-badges.md`, `workspace-task-fields-screens.md` and `workspace-board-import-fields.md` (PRs #19473, #19721, #19831, #19938, #19835, #19683, #19462).

## What does it change for running sites?
- No data moves: a field's "On the card" and every value stay. After the update a card shows all its marked fields, and the places that showed none show them.

Related: docs/memory/workflow/decisions-made-workspace-62.md, docs/memory/workflow/decisions-made-workspace-89.md, docs/memory/workspace/workspace-task-fields-screens.md
