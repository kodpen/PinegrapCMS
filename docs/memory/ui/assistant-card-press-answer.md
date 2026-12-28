---
name: assistant-card-press-answer
description: A press on an Assistant card (Apply, Dismiss, Apply all, a leave, a bulk step) while the talk is drawn again: how its answer reaches the card on the screen, and when a sync redraws
module: assistant_panel
---

## What happened to a press during a redraw?
- Pressing Apply as the browser window was entered applied the change, but the card went on waiting with its buttons (#21838): `focus` starts `assistant_talk_sync`, its answer drew the talk again, and the press then replaced the card that was no longer on the page.
- A talk whose request runs is drawn again every 3 seconds, so any press in it could lose its answer the same way.

## How does the answer find the card now?
- `pg_assistant_cards.js` keeps the presses under way in `presses`, by what they decide: `card:<change id>`, `all:<answer id>`, `leave:<request id>`. A card drawn while its press is under way has its buttons off and takes the same answer, a refusal's sentence too.
- A bulk change's next slice is one call however many times its card is drawn, and each card on the screen follows it; before, a redraw stopped the slices until the page was read again.
- What an answer does once (open a flow's editor, show it on the canvas) is done by the pressed card alone.
- The feedback and permission cards keep their own state by id, and the questions' stack stands outside the log: a redraw takes nothing from them.

## When does a sync draw the talk again?
- `refresh()` of `pg_assistant_talk.js`: when a request runs, a line changed, or the questions drawn in the stack are others than before. The key `questions` alone says nothing: until the stack's script is loaded every answer holds it, empty.

Tests: `tests/assistant_card_press_test.php` runs the talk in node on a small document.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/ui/assistant-panel-cards-all.md
