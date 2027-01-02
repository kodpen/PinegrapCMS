---
name: agent-answer-with-close
description: An agent's or Claude's channel answer and the close of its request are one transaction (answer_write.php): what a cut process leaves, sending again, how the wake is finished (#24292)
---

## What happens when the server ends the process in the middle of an agent's answer?
- The close, the message and the message's id on the request are written in one transaction (`ws_answer_write()` in `includes/workspace/answer_write.php`), called by `ws_message_send()` when its options carry `closes`. Ended before the commit: the request is open, no message stands, and the same answer can be sent again. Both tables are InnoDB from their first step.
- Everything that leaves the database (rings, webhooks, the push door) comes after the commit. In the transaction stand only the offer to conclude, and under Claude's answer the filled form (a file), the task drafts, the change cards and the page proposals.
- A failed query in it undoes all of it: 503 `service_unavailable`, the request open.
- Before (#24292): the request was closed first; a process ended after that lost the answer, and the next try got 409 `closed`.

## What does an agent get when it sends an answer again?
- Not written the first time: 200, as a first answer. Written: 409 `closed` with `error.reply_message_id` and words naming that message. 409 `closed` without it: closed without an answer of the agent's.
- Of answers sent at the same moment one closes the request (the conditional update inside the transaction); the others get the 409.

## How are the agents an answer names woken when the process ended after the message?
- The commit leaves a mark in the request's `ai_state`: `answer_wake` {`by`: whose id the wakes are asked as, `tries`}. `ws_answer_wake()` wakes, turns the eye into a tick and takes the mark off last.
- `ws_answer_wake_finish()` finishes a marked request: on every tick of the general job and with the queue's other work (`ws_agent_waiting_hand_over()`), and when the same answer is sent again. It makes three tries, for requests up to three days old.
- It skips every agent with a request for that message already, waiting at the hourly brake or handed over with later messages included (`ws_answer_wake_had()`); a push door not knocked since its request was made is knocked.
- A process still at work holds the request's `GET_LOCK` (`ws_answer_lock()`), given back by the database when it ends: a marked request whose lock is taken is left alone.

## What may not be added to the transaction?
- A `START TRANSACTION` (it commits the one that is open), an outside call, a ring or a webhook. `ws_change_chain_store()` takes `$within` and uses a savepoint; what follows stored cards is `ws_changes_stored()`, after the commit.

## What is not finished after a cut?
- A process ended right after the commit tells no person the message mentions, sends no webhook of it, and an asked `conclude` is not done: as for any message of the Workspace.
- Claude's answer wakes no agent, so it leaves no mark; its tick and a leave given for its cards are not taken up again.
- Requests closed without a message before this change look as those closed with `no_answer`: same status, no reply, the eye kept. They are left.

## Which other answers were looked at?
- A run on a task (`ws_task_delegation_answer()`): text and close are one UPDATE; only the notice can be lost.
- A Site keeper question: one transaction too (`ws_keeper_question_write()`, `site-keeper-agent-answer.md`).
- A flow job (`ws_assist_claude_answer()`): one transaction and a finish that runs again (`assist-job-answer-cut.md`, #24306).

## Tests
- `tests/workspace_agent_answer_write_test.php`. On a sandbox (2027-01-01) the process was killed after each step, over HTTP with an agent's key.
