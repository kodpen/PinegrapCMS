---
name: flow-send-start-boxes-hunt
description: Bug hunt of the boxes a flow starts and reaches people with (2026-12-22): start keys, mention, join, sending hours, no-order start; what was fixed, what read clean, what was left
---

## What was fixed?
- One start, two runs: a request that died after its flow started left the start to be carried out again by a new anchor run, whose number was the key, so a second run sent everything twice. `ws_flow_anchor_start_key()`: `event:<number>-<second queued>` (the payload's `_event`, given by `ws_events_start()`, never kept in the run), `at:<anchor>:<time due>`, else `sched:<anchor run>` (a join, by hand, a chain).
- A customer who stopped ordering was started again after their contact was merged: the key names the contact, and a merge gives the order to the one that stays. The scan now looks for the last order in the keys (`ws_flow_no_order_started_where()`).
- A mention was looked for in the plain text, where a tagged department, person or application reads `@name` and code loses its signs: tagging the department Stok, or writing the mention in a code span, started the flow Stok. Now `ws_flow_mention_words()`.
- A join box on a private channel went on starting its flow, newcomer's name and all, after the flow's owner had left the channel. `ws_flow_anchor_start()` asks the channel again (`ws_flow_join_refusal()`), as it does for a row and a mention box.
- An event's payload over 8 KB (a table row with a long text, a long guest message) was dropped whole, so the run knew no record and every `{{trigger.*}}` was empty. It is kept whole; the queue's TEXT column bounds it.
- A box waiting for its sending hours kept "sends at Tomorrow 09:00", read as another day after midnight, on the run view and in webhooks. Now the date (`ws_flow_hours_moment()`).
- Tests: `tests/workspace_flow_send_start_hunt_test.php`.

Related: docs/memory/workspace/workspace-flows-overview.md
