---
name: flow-message-ceiling
description: A flow writes at most 1,200 channel messages in an hour (#21125): counted for the flow, the run stops whole, its other boxes are held and go on with Try again; how the hour is counted
---

## How many messages may one flow write in an hour?
- 1,200 into channels (`WS_FLOW_MESSAGES_HOURLY`, `flow_runs.php`, beside 60 starts an hour and 200 boxes a run), counted for the flow and not for its owner. Architect (2026-12-25): a constant, no setting on the flow and no column.
- The box that would write the next one writes nothing. Its report says "This flow has written 1,200 messages in the last hour; the run stopped here." and the owner gets a failed run's notice (its "Tell me" choice counts). The next start after the hour runs as usual.
- No arrow on failed is taken and the box's own tries are not spent.
- Two requests carrying out boxes of one flow at the same moment may each write one more.

## Which boxes are asked? (`ws_flow_box_messages()`)
- Post a message, Ask for a check-in, Ask for approval, Ask an agent; a summary and an assistant's job with a channel; an MCP or change box that asks its owner first; a change box of a converted scheduled action with a channel; Bring a customer into a channel (its template writes three).
- A new box that writes into a channel gets its line there.
- Counted but not asked: the card of an assistant's job that waited in the queue, a change written after its approval. Not counted: the result line of an approval or a poll, a discussion's copy in its channel.

## How is the hour counted?
- By the messages themselves: each names its flow in `asked_place`, `unattended:<flow id>` (`ws_flow_writing()` is set while a box works). A run keeps too little: a box tried again writes over its result, and an agent's box that failed names no message.
- `ws_messages_of_flow_lately()` reads the rows of the last hour by the primary key (`ws_messages_floor()`). Measured on 500,000 rows (MariaDB 10.11): 0.5 ms, 10 ms with 20,000 messages of others in that hour. (confirmed 1, 2026-12-26)
- Messages written before the update name no flow, so the first hour after it counts from zero.

## How does a run stop whole? (`ws_flow_run_stop()`)
- A failed box alone would not do it: inside a loop it fails its item only, beside a branch the others go on.
- The box fails with `effect` = `stopped` (`WS_FLOW_STOPPED`), the run ends failed at once. That box gives the reason in the notice, card, run line and webhook, whatever failed before it.
- The other boxes are held, not skipped: a ready one waits with `wait_key` = `held`, a waiting one keeps what it waits for with `wake_at` 0 and no event, so nothing wakes it. A box another request had taken is held by `ws_flow_step_settle()`. The run view shows them as waiting.
- Try again or Skip on a failed box of the run, also "Try the failed ones again", lets them go on (`ws_flow_run_resume()`): a loop with its next item, an approval already asked is not asked twice. Within the hour Try again stops the run at the same box and writes nothing.
- Any other brake that must stop a run whole calls the same function.

Tests: `tests/workspace_flow_message_ceiling_test.php` (the runner over SQLite, `tests/helpers/flow_runner_run.php`), `tests/workspace_message_count_test.php`.

Related: docs/memory/workspace/flow-message-brake.md, docs/memory/workspace/workspace-flows-retry-skip.md, docs/memory/workspace/workspace-flows-for-each.md
