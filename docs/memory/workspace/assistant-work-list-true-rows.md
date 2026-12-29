---
name: assistant-work-list-true-rows
description: What a proposing call leaves on the work list of an assistant's answer: "Prepared a proposal" only where one was, "Proposal not made" for a refused one, no row for rules (#22588)
---

## What does a proposing call leave on the work list?
- Kept: "Prepared a proposal". A bulk change that leaves rows out is kept too: its card says which.
- Refused or failed (`error`): "Proposal not made", with the x.
- The rules of a kind given in place of a card (`rules`, `ws_ai_change_kinds_gate()`): no row. Nothing went wrong and the call is made again.
- `propose_scheduled_action`: no row when it is taken. The step that drafts writes it (`ws_scheduled_draft_ai_drafted()`): "Prepared a proposal" for a draft kept, "Proposal not made" with the x for one that was not. A sentence a flow is drafted for instead gets no row of its own: the flow's call has one.
- Before, a row was worded by its tool's name alone, so all of these said "Prepared a proposal", the last two with a check.

## Where are the words read?
- `ws_talk_work_rows()`: a talk's open and folded list. A tool whose name begins with `propose_` is a proposing one, so a new one is worded too.
- The short answer to a line written meanwhile is given each row's words, and "(refused, not done)" after a refused one of any tool: the mark on the screen is not in the words (`assistant-talk-short-answer.md`).
- A channel lists only drawn pieces; a flow box's job has its own log (`refused`, `ws_assist_log()`); Claude's rows are those it names itself.

## What is left?
- The other tools keep one wording with a check or an x ("Wrote a document" and an x).
- A refused tool that writes at once does not hold back the answer of its turn: #22589.

## Tests?
- `tests/assistant_panel_cards_test.php`, `tests/workspace_assistant_talk_short_test.php`, `tests/workspace_scheduled_draft_change_test.php`.

Related: docs/memory/ui/assistant-panel-cards.md, workspace-ai-turn-calls.md
