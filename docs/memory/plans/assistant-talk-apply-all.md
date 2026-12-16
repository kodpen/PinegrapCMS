---
name: assistant-talk-apply-all
description: Plan assistant-talk, step AT15 (owner 2026-12-16): the proposals of one answer in the Assistant decided together, "Apply all" and "Dismiss all" under its cards
---

## What is it for?
- Owner (2026-12-16), after an answer in the panel's Assistant that proposed "Closed to search engines: No → Yes" for some ten pages, each on its own card: "güzel çalışıyor diyebilirim. bir tek o turda sorulan soruları toplu onaylama da olsa iyi olur."
- Today every card is decided by its own "Apply" or "Dismiss" (`ui/assistant-panel-cards.md`): ten proposals are ten clicks.

## How is it put together?
- Under the last card of an answer that has two or more cards still waiting with buttons: one foot row, "Apply all (9)" (fill) left, "Dismiss all" (ghost) right, in the cards' own look. The figure counts the waiting cards.
- "Apply all" asks first, in the look's confirm: "Apply 9 changes?", as "Approve all" of a flow's work card does (`workspace/workspace-flows-assist-card.md`). "Dismiss all" does not ask.
- One answer only: the row never reaches the cards of another answer.
- A card that says "Decide it in the Workspace." is not counted and not touched.
- While the request runs both buttons and the cards' own buttons are off. Then every card is drawn as it stands after, each with its own line ("Applied · 11:33", "Dismissed", or the failure's sentence), and under them one sentence: "9 applied." or "7 applied, 2 could not be applied."
- A change that fails does not stop the rest; what failed keeps its card with its sentence.
- The row leaves when fewer than two cards wait. Undo stays a card's own; there is no "Undo all".
- It holds wherever `pgAssistantCards.under()` draws: the panel, the Workspace, the dashboard's card as far as it draws cards.

## What road does a change take?
- One request for the answer and the decision. Each change goes the road a single card's does: refused when it was not proposed in the person's own talk, then the Workspace's own action through `ws_handle_action()`, with the person's rights. No second road writes a change.
- No table, no column, no setting.

## The step (claim as `[plan:assistant-talk] AT15 — proposals decided together`)
The plan's holder marks lines `free`; a line without the word waits.

- AT15 (M) `free` after AT14, which changes the same script: the row, the request, the sentence. A pure function gives the row and the sentence from an answer's cards; tests of it and of the request's refusals, red first. Screen check: an answer with one card (no row), with several, a mixed result, a card decided in the Workspace beside them; dark and light, 360 px.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/plans/assistant-talk-add-file.md
