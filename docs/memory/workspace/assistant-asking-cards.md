---
name: assistant-asking-cards
description: The one builder of every card on which an assistant asks for a yes (pgAssistantAsk.card): the order of its parts, the button words and ranks, the decided line with its arrow, how a new card kind joins
module: assistant_panel
---

## How is a card built on which an assistant asks for a yes?
- `window.pgAssistantAsk.card(spec, look)` in `assets/js/pg_assistant_ask.js` draws them all, in one order: icon and title, one sentence on what a yes does (`does`), the facts as rows, the notes, then the buttons: the yes first and filled, the other ways quiet, the no last. `paint()` draws the same node again after a press; `trouble()` is a failure's sentence on it.
- Why one: each kind laid itself out, so the same yes had another word, place or rank from card to card (#21168).
- The register is `KINDS`: change, chain (`ui/assistant-chain-card-drawn.md`), design, setting, flow, task, leave, permission, bulk (the row "Apply all"), feedback (a report to the platform), fill (values waiting for the open form), setup (`assistant-setup-card.md`) and door (`agent-door-ask-card.md`). The node carries its kind as `data-ask`.
- The callers keep what a press does: `pg_assistant_cards.js`, `pg_assistant_permission.js`, `pg_assistant_feedback.js`, `pg_assistant_fill.js`, `pg_assistant_setup.js`. The Studio hands in its own classes as `look` (`placePermissions()` in `designer_ai.js`).

## Which words do the buttons have?
- Apply, Dismiss, Undo wherever they mean the same; "Open as a flow" and "Open the task" where the yes opens something; "Give the permission"; "For this job", "This time", "No"; "Allow", "Allow for good", "No" (`sale-flags-ask-a-person.md`, `assistant-standing-leave.md`). A page design's "Take back" is "Undo".
- The sentence comes from the server: `ws_talk_change_does()` for a change, a literal in the other shapers. A yes that cannot be undone says so there.

## What is left of a decided card?
- One quiet line, "Applied by Zehra · 15:24" (`ws_talk_decided_line()`: what, by whom, when, as far as known), its later ways (the document it made, Undo, Open the flow; `assistant-card-made-document.md`), and an arrow that opens the title, the sentence and the facts to read. No yes and no no comes back.
- A card opened stays open while the talk is drawn anew (kept in the page, by kind and id).

## Can a decided card be answered twice?
- No, and the server holds it, not the missing button: each kind's writer reads the row's state again or writes with `WHERE status = 'pending'`. The same request sent a second time was refused for every kind on a sandbox: a proposal, a setting, a flow, a task, a page design, a job's leave; the permission answers that it was given (confirmed 1, 2026-12-26).
- A page design's Dismiss wrote without that condition before #21168; two presses at once are held now.

## What does a new kind have to do?
- A line in `KINDS`, and its parts handed to `card()`: no title, foot or decided line of its own.
- On the server the card's data has `ask` (the kind) and `does` (the sentence), its decided line from `ws_talk_decided_line()`.
- A sample in `assistant_ask_cards_samples()` of `tests/assistant_ask_cards_test.php`: the test walks the register and fails on a kind with no sample, on a server `ask` the register lacks, and on an assistant script that draws a yes button itself. A sample on Design examples too.

## Can a card ask for something typed?
- One field: `spec.field` {label, type, help}, after the facts. The part is `node.askField`: `tell()` its error, `busy()`, `take()` what was typed, emptying it. The same node stays however often the waiting card is painted; Enter presses the yes. Decided, it is emptied and gone. The spec names no value.

## What does it cost?
- A talk of 50 cards: 162 queries before and after, 57.8 → 62.2 KB, about the same time (117 and 126 ms, sandbox, 2026-12-26).

Related: docs/memory/workspace/assistant-job-leave.md, docs/memory/workspace/assistant-permission-card.md, docs/memory/ui/assistant-panel-cards.md, docs/memory/ui/look-design-examples-talk.md
