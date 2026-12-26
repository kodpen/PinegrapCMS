---
name: agent-question-stack-sheet
description: The stack of open agent questions on a phone, under 576 px (AQS3): the one line above the message box, the sheet from the bottom, what closes it, the keyboard, turning the phone on its side
---

## How does the stack stand on a phone?
- Under 576 px one line stands in a row of its own above the message box: the amber tile, "Agent questions", the pill with how many wait. A question never opens by itself, and nothing lies over the message box. With the keyboard up the line hides (`body.ws-keyboard`).
- A press opens the card as a sheet from the bottom over a dimmed page: the same `questionCardNode()` with the same rules of answering (`agent-question-stack-cards.md`), 44 px targets, 56 px thumbnails on the rows. The bar's chip leaves the questions out on a phone too, and an answer's line is drawn as on a wide screen.
- The fold button, a press beside it, Escape or Back close it, and so does the last answer. The focus goes back to the line; without one to the button beside the field, so no keyboard comes up.

## How is it built?
- `openQuestionSheet()`, `closeQuestionSheet(then)`, `leaveQuestionSheet()`, `fitQuestionSheet()` in `pg_question_stack.js`; `.ws-qs-sheet`. While it is open `stack.root` is the card in the `<dialog>` and `stack.line` the line in the page; closed, `stack.root` is the line again. `stack.wide` says the form that is drawn.
- What acts on the page (Open in the conversation, "Put my words in the message box") runs in `closeQuestionSheet(then)`: under an open dialog the page is inert, its live region too, so the sheet has one of its own (`sayQuestions()`).
- `questionSheetRoom()` (pure): 85% of what is seen; with the keyboard up the sheet stands on it and takes what is left. The keyboard takes from `visualViewport` alone, not from the page.
- For 500 ms after it opened no press answers: it slides in under a finger that taps twice.

## What does turning the phone do?
- A sheet in use becomes the card of the wide form, with words, focus and caret; a card whose part has the focus becomes the sheet. Otherwise the line stands. A picture being looked at stays; the form changes once it is closed.

## What was met?
- A least height on the rows of a scrolling grid lets it squeeze them until their words overlap: `grid-auto-rows: max-content`.
- The picture viewer stood under the sheet: `ui/panel-picture-viewer-focus.md`.
- Back is the browser's own closing of a `<dialog>` (Android); an iPhone's swipe leaves the page, as from every sheet of the panel.

## How is it tested?
- `tests/workspace_question_cards_test.php`; the phone's card on Design examples under "Question stack".

Related: docs/memory/workspace/agent-question-stack-cards.md, docs/memory/workspace/agent-question-stack-server.md, docs/memory/workspace/workspace-channel-composer.md
