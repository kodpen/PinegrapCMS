---
name: workspace-flows-assist-answers
description: An assistant job's question answered on its card, and a decider's reply under the card as a further instruction: who is read, the replaced proposal, the cap of 5
---

## Where is it?
- `includes/workspace/assist_answers.php` (prefix `ws_assist_`), loaded after `assist_diff.php`; tests `tests/workspace_flow_assist_answers_test.php`. The job: `workspace-flows-assist-jobs.md`; the card: `workspace-flows-assist-card.md`.

## How is a question answered?
- `ask_question` keeps `{text, choices}` (up to 4) on the item. While the job waits, a decider sees the choices as buttons, "Leave it" and a field "Write an answer" with Send (`ws_assist_card_answer_html()`); others read "Choices: …".
- Architect (2026-12-26): on a question whose record the reader may not open only "Leave it" stays, no answer field. `ws_assist_answer_check()` refuses a typed answer or a choice there too, on the card and over the API (403).
- Action `ws_assist_answer` (job_id, item_id, answer, leave) → `ws_assist_answer()`: the answer goes into `ws_assist_items.answer` (500 characters). "Leave it" stores its words, the item becomes `nothing`, no request.
- Any other answer: job `running`, item `answered`, a further request of the job (`ws_assist_followup_add()`, its `message_id` the card) with record, question and answer (`ws_assist_answer_brief()`); the item's `request_id` points at it; the turn touches only it. Written together: `assist-answer-with-request.md`.
- The row then reads "Answer: <choice> · <assistant's sentence>" (or the proposal's line, its tile violet).

## How is a reply under the card read?
- `ws_message_ask_assistants()` calls `ws_assist_reply_after_send()` for a person's message whose `parent_id` is a job's card. While the job waits and the writer is a decider, it becomes a further request (`message_id` the reply) with the pending proposals and the reply (`ws_assist_reply_brief()`); log line `reply`.
- A reply to a card is never also an ordinary Pinegrap AI request unless it names the assistant.
- The assistant's answer is written under the card as a reply to that message, by the card's writer (`ws_assist_card_writer()`); its failure too ("The assistant could not answer: …"). Its words only when the whole channel is told them (`workspace-flows-assist-told.md`).
- A new proposal for a record replaces the pending one (`ws_assist_replace_older()`): dismissed with the note "Replaced", log `decided` status `replaced`; a bulk change only by one of its records and field. A chain is replaced whole or not at all: `assistant-chain-rows.md`.

## Who is read, and how often?
- Answers and replies only from the box's deciders as they approve (`ws_assist_reply_reader()` = `ws_assist_decider_is(…, 'apply')`); staff who may only set aside do not instruct. Others' replies are not read.
- `WS_ASSIST_REPLIES_MAX` 5 replies a job, and none once the job's `token_budget` is spent (`ws_assist_reply_refusal()`); the refusal is written under the card.

## How does the job wait now?
- `ws_assist_job_holds()`: pending proposals, or unanswered questions while the decision time runs, keep the job `waiting`; a question-only job waits too. At `decide_until` the hourly look closes, and an unanswered question still ends the box by "Has a question".
- A further request sets the job `running` again; afterwards it waits under the same `decide_until`.
- A further request is one with `message_id` > 0; whose its proposals are: `assist-apply-none-whole-job.md`. After an answer the job's closing words are the answer's, a reply never writes them (`workspace-flows-assist-words.md`); its failure or time-out fails only its item or reply, never the job (settle reads failure from the job's own request, `message_id` 0). Its time runs from its own `created_at` (`ws_assist_recheck_verdict()`).

## What does the drawer add?
- "Have the assistant correct it" (`ws_assist_diff_correct_html()`, a decider, job waiting, pending proposal): closes the drawer and starts a reply to the card in the writing box with "<record title>: ".
