---
name: site-keeper-agent-answer
description: An agent's answer to a Site keeper question, its keeper, its proposal and the close are one transaction (ws_keeper_question_write()): what a cut or a refused proposal leaves
---

## What happens when the server ends the process in the middle of the agent's answer?
- `ws_keeper_question_write()` closes the question, makes the keeper where none lives and keeps the proposal in one transaction (#24333). A cut or a failed query leaves the question open and nothing written (503 `service_unavailable`); the same answer sent again is taken. Before, the question was closed first: a cut left it answered without a plan, and the next try got 409.
- Of two answers at once one closes it, the other gets 409 `closed`.
- A proposal that is refused ("The Site keeper has changed in the meantime") closes the question with that reason on it. A keeper a person sets up in the same moment makes the write fail instead: open, and the answer sent again is proposed to that keeper.
- Nothing in it reaches outside the database, and nothing may begin a transaction: `ws_keeper_propose()` and `ws_keeper_permission_write()` take `$within`. Nothing follows the commit but the reply.
- Fail, Cancel, a newer question and the lapse write one statement or none.
- On a sandbox the server process was killed at the keeper's and at the proposal's write, over HTTP with an agent's key (confirmed 1, 2027-01-01).

Tests: `tests/site_keeper_plan_queue_test.php`.

Related: docs/memory/workspace/agent-answer-with-close.md, docs/memory/workspace/site-keeper-agent-plan.md
