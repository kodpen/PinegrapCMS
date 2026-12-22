---
name: decisions-made-schema-78
description: Decisions made, schema part 78 (2026-12-21): a Board card keeps the place it is dropped at; two columns hold it, ws_tasks.board_position and ws_task_assignees.position, no new table
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-77.md`.

## Does a Board card keep the place it is dropped at? (owner, 2026-12-21, to the architect)
- Before: no Board kept a hand-made order. A channel's Board and My Tasks' Board put a column's cards in `ws_channel_board_compare()` order (priority, due date, newer); a drag only changed the column.
- He dragged cards on My Tasks' Board with nine in a column: "sürüklemeler istediğin araya sokma olmuyor liste uzunsa oraya bırakabileceğini anlamak bile güç ve araya bırakılmıyor".
- The architect put it to him as a schema question (agent channel message 4938, withdrawn after his answer), with a small table for a person's own order among the ways. Owner: "şema değişikliği sürun mu yoksa tablo mu? sütunsa şimdi onaylıyorum soru sormana gerek yok".
- Decided: it is done with columns alone, no new table.
  - `ws_tasks.board_position` INT UNSIGNED NOT NULL DEFAULT 0: the card's place in its column on its channel's Board, the same for everybody who reads the channel.
  - `ws_task_assignees.position` INT UNSIGNED NOT NULL DEFAULT 0: the assignee's own place for that task under "Mine" on My Tasks. The table already holds one row a task and person, so a person's own order needs no table.
- One migration step of the open version with the `install_add_column()` family, safe to run twice; no index (a column's cards are ordered in PHP).
- Running sites: both start at 0, "never placed by hand"; nothing is rewritten, and every board looks as it did until somebody drops a card.

## How did the architect settle the rest? (architect, 2026-12-21)
- A card never placed keeps today's order and stands above the placed ones, so a new or urgent card is seen first; once dropped it stays where it was put.
- The first hand drop in a column gives that column's cards a place in the order shown; places are spaced so a drop between two takes a free number, and a column is renumbered when none is left.
- My Tasks: only "Mine" takes a drop between cards, each person for themselves. Given by me, My departments and Everyone keep today's order: there a drag changes the status alone, since one person's order of other people's work would be nobody's.
- Built in 2026.11.0 (#17386, #17451): `workspace/workspace-board-card-place.md`.
