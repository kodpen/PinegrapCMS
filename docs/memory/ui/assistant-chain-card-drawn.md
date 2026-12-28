---
name: assistant-chain-card-drawn
description: How the one card of a chain of changes is drawn and pressed in every assistant window and under a channel answer: its lines, ticks, the run step by step, the danger confirm, who sees no button
module: assistant_panel
---

## Which script draws the card of a chain of changes?
- `assets/js/pg_assistant_chain.js` (#21856), `window.pgAssistantChain.card(data, given)`, on `pgAssistantAsk.paint()` with the kind `chain`. It is in the bundles of the panel, the Workspace and the Studio, so the Assistant column, the Artifact Canvas, the Studio's Assistant tab, a talk, a channel's answer and a task show one drawing. The dashboard's Assistant card opens the column.
- The data is `ws_change_chain_talk_card()`: `chain` (`workspace/assistant-chain-card.md`), `words`, and a plain card's keys for lists that only read (`rows`, `line`, `status`).
- One chain drawn in two places is one state: a press repaints both, and the object a window keeps is changed in place, so its next redraw shows the same. A switch, tick or text set in one place shows in the other at once, and a press asks the needed ticks of the place it was made in (#22652).
- A tick a step needs is kept over a redraw only beside the same sentence, as on a single card (`workspace/workspace-change-choices.md`); a switch and a text stay as set.

## What does a press do?
- It goes only through `ws_ai_chain_step`, one step a request; what a step's own box or switch holds goes with that step's request.
- "Apply 3 steps" counts the ticks. Steps left unticked are first left out (`skip`), then the ticked ones run in order. A tick a later ticked step waits on is locked.
- While they run each line's word changes in place: Waiting, Being applied…, Done or Failed. A failure shows its reason, the rest read "Not done", and the foot is "Try again from here" and "Leave the rest".
- "Dismiss" closes a chain of which nothing ran (`leave`).
- A chain with a step that gives money back opens the danger confirm first, naming each amount and where it goes. Cancel sends nothing.

## What is left when it is over?
- One line, "Applied · 3 steps · 15:24" or "2 of 3 applied · 15:24", and under it a line a step with the record it made as a link, its reason, what the look after applying found, and Undo on a step that allows it.
- The record in the card's head is not repeated on its steps.

## How are the documents a chain made drawn?
- After the record's tag a link with the file's kind as its word, "PDF", or "SVG" and "ZPL" for a label kept so, in a new tab (`fileOf()`); without a file its note, "No PDF yet: it is a draft". The rules: `workspace/assistant-chain-pdfs.md`.
- In a channel, above the buttons of an open card, the tick "Put the PDFs in this channel" and who will be able to open them (`filesRow()`). While a run is on it is disabled.

## Who sees what?
- Only the person who asked has ticks and buttons; another member reads "Only Ada can apply these steps."
- A reader without a record's right reads the kind's word, never its title.
- There is no Edit: the server takes no edit of a chain's step. A step asked for differently is asked again.

## How long does it take to read?
- A talk of forty lines with twenty chains of two steps: 65 ms and 641 queries for its lines and cards, 0.3 s to open the column (sandbox, 2026-12-27). A chain's card is built from the entries its answer was read with, and once: a talk's lines keep the card their messages were given.

Tests: `tests/assistant_chain_card_test.php`.

Related: docs/memory/workspace/assistant-chain-card.md, docs/memory/workspace/assistant-chain-apply.md, docs/memory/workspace/assistant-asking-cards.md
