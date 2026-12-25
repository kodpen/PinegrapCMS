---
name: agent-question-stack-cards
description: The stack of open agent questions above the message box (AQS2): who sees it, the layers, the card, the answer and its line, the fold, the height rule, the keyboard, what a look brings
---

## What is the stack of question cards?
- The agent questions that wait for the reader (`question_stack`, `agent-question-stack-server.md`) stand as cards above the message box of the channel, oldest first, from 576 px (AQS2, #19991); under it as a line and a sheet (`agent-question-stack-sheet.md`). The question's own box in the conversation stays; both give the same answer by the same call (`ws_poll_vote`).
- None in a discussion's panel, a direct message, an earlier version, on the other tabs, for a guest or a reader who is not asked.
- `questionHolder()`, `drawQuestions()`, `questionCardNode()`, `fitQuestions()`, `answerLineNode()` in `workspace.js`; `.ws-qs-*`, `.ws-answered-*`. Pure: `questionStackRoom()`, `questionStackNext()`, `questionStackKey()`, `openItemsBesideStack()`.

## How is it answered?
- By the box's rules: one answer and no "Other" is the press itself; several answers or "Other" tick, then Send (architect, 2026-12-24: the box's rule, though the drawing answered on the press). The foot says the box's sentence. After the answer the next question takes the front, the last one gives the focus to the message box.
- One press answers once: the card is off while its answer is on its way, and for 400 ms after the front changed no press or figure key counts (the second press of a double click meets the next card).
- A refusal, or a question that left while words were written in it, says so in an amber line of the stack; the words stand there with "Put my words in the message box".
- Ticks and words not sent are kept by question (`questionDrafts`) over a look, a fold, another tab and another channel, until the page is left.

## How wide is it?
- 38rem at most (`.ws-qs-host`), never wider than the message box. A poll in the conversation keeps 34rem (`--ws-flow-col`). It was a poll's width until the owner, trying it on a live site, wished the card a little wider (#20872).

## How high is it, and when is it folded?
- At most half the conversation's height, never leaving it under 160 px; the question and the rows scroll. Room = pane + stack, so folding never changes the rule's answer.
- What is said about a question that left stands over the folded line too; folding takes a word without the reader's own away.
- Under about 472 px of room it starts folded. The reader's own choice is kept for the channel in `sessionStorage` and wins.
- The first question that comes while the reader is further up comes folded, so it covers nothing being read.

## What does a look change?
- The stamp is sent only where the stack is drawn, line or card. The card in front stays; a new question joins at the end; the card is drawn again only when it changed, with the focus and the caret put back, never while an input method composes.
- While the conversation scrolls the drawing waits 250 ms: a pane that changes height during a jump is taken back to its end (`followEnd()`).
- An answer asks a look without `scroll`: a reader further up is not taken to the end.
- A new question is said once: by the conversation's own line when its message came with the look, else "… asks you a question: …" (a discussion's).

## What is the answer's line?
- "<name> answered", the question quiet, the answer strong, on faint teal; a press goes to the question, the chevron opens it in place, read only, from the payload `answer_line`. In a column under 26 rem the question is left out of the closed line.

## What was met?
- Rules on `.ws-qs-*` that share a node with `.ws-poll-*` stand after the poll rules of `backend.src.css`: equal strength, the later one wins.
- `pg-icon-button[aria-expanded="true"]` draws a pressed ring: the fold button carries none.

## How is it tested?
- `tests/workspace_question_cards_test.php` (node), `workspace_agent_question_stack_test.php`. On Design examples: "Question stack", `pg_look_examples_question_stack_pattern()`.

Related: docs/memory/workspace/agent-question-stack-server.md, docs/memory/workspace/agent-questions.md, docs/memory/workspace/poll-agent-question-box.md, docs/memory/workspace/workspace-channel-bar.md
