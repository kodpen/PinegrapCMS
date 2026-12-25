---
name: assistant-asking-cards
description: The one builder of every card on which an assistant asks for a yes (AS1): the order of its parts, the button words and ranks, the decided line with its arrow, how a new card kind joins
---

## How is a card built on which an assistant asks for a yes?
- One builder in `assets/js/pg_assistant_cards.js` draws them all, in one order: icon and title, one sentence on what a yes does, the facts as rows, the buttons (the yes first and filled, the others quiet, the no last).
- A decided card folds to one quiet line with an arrow that opens it again to read; it is never answered twice.

Related: docs/memory/workspace/assistant-job-leave.md, docs/memory/workspace/assistant-permission-card.md, docs/memory/ui/assistant-panel-cards.md
