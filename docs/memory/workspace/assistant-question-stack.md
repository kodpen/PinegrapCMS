---
name: assistant-question-stack
description: The questions an assistant asks before a job, as a stack of cards above the field of a talk (AS3): the code shared with the channel, the one Send, answers kept over a reload, the answered line
module: assistant_panel
---

## Where do a talk's questions stand?
- Above the field of a person's own talk, wherever it is mounted, as the channel's stack: four layers in sight at most, a line and a sheet under 576 px, the channel's keys (#21377).
- The cards are one code: `window.pgQuestionStack(kit)` in `assets/js/pg_question_stack.js`, taken by the channel (`workspace.js`) and by the talk (`assets/js/pg_assistant_questions.js`). What differs is a method the talk replaces: `pollLayout()` (a click ticks, never sends, also in a question without "Other"), `questionKept()`, `questionFootNode()`, `questionRoom()`, `questionSaid()`, `answerQuestion()`.

## When does an answer go?
- Owner (2026-12-26, `workflow/decisions-made-product-390.md`): not before every question is answered or passed over; one Send takes them all, so the assistant is woken once.
- A choice brings the next question without an answer and can be changed. The button is "Next question" until each has an answer, then "Send". A single question has "Send" from the start. With several answers the button goes on, not the tick.
- "Go on without answering" sends what is answered; a question passed over stays as a plain line of the talk.

## What does a yes to the screen do at Send?
- The card of `assistant-screen-question.md` is an ordinary card. When its choice is one of the two yes ones (`screenYes()`), Send first lets the holder turn "Watch my screen" on (`opts.watchAsked`) and carries the text, and the picture when it was chosen, with the answers.

## Where are answers kept before Send?
- In the tab's `sessionStorage`, `pg-assistant-answers:<request id>`, so a reload keeps them and another tab does not see them. They go with the Send the server took, or when the round left.

## What if a Send is refused?
- The answers stay, and the server's sentence stands in the card it names (`data.poll_id`), else in the front one. The refusal brings the questions as they stand and the talk is read again.
- Tried on a sandbox: a call that never came back and an assistant switched off keep every answer. A round answered in another tab, stopped or cleared leaves with the sentence that says so. A deleted question leaves alone, the rest wait.

## What does a talk without questions load?
- None of the stack: `pg_assistant_talk_questions_kit()` gives the scripts' addresses and the words only with a waiting question or an answered line, and the talk fetches them then (35.6 KB, 11.5 KB packed). Every panel page carries 1.3 KB of script and 0.4 KB of style more. (measured 2026-12-26)

## What does the talk's log show?
- A question that waits is read in its card and has no line; once answered it is one line that opens to question and answer (`withoutAsked()`, `line()` in `pg_assistant_talk.js`).

## How is it tested?
- `tests/assistant_question_stack_test.php` (node), `tests/assistant_job_questions_test.php`; the shared cards: `tests/workspace_question_cards_test.php`.

Related: docs/memory/workspace/assistant-job-questions.md, docs/memory/workspace/agent-question-stack-cards.md, docs/memory/workspace/agent-question-stack-sheet.md
