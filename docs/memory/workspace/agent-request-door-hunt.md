---
name: agent-request-door-hunt
description: Bug hunt of the app agent's request door (agent-requests routes, instructions, queue): three faults fixed and what read clean
---

## Which area?
- `includes/workspace/api_agent_requests.php` (list, claim, brief, answer, fail, progress, wake, report), `api_agent_instructions.php` and `agent_instructions.php` (text and `instructions_version`), `agent_door_guide.php`, and `agent_queue.php` (a message's wake into a queued request, the knock and its retry, the day's expiry). Tests: `tests/workspace_agent_request_door_test.php`, `workspace_agent_queue_test.php`, `workspace_agent_progress_test.php`.

## What was fixed? (#15929)
- A request whose asking message was deleted could still be claimed and answered: the answer, or a fail's reason, was written under the deleted message with the asker mentioned. The claim or answer now cancels it and answers 409 `closed` (`agent-request-closed-by-site.md`).
- A request put back in the queue by an edit after its claim kept the last run's progress note in `ai_state`; the next claim showed it under the message. The claim clears it (`agent-progress-note.md`).
- The day's cancel of an unclaimed request did not settle a flow's agent box waiting on it; it waited up to an hour for the box's look.

## What read clean?
- The claim is atomic: one `UPDATE … WHERE status IN ('queued','sent')` and the affected-row count; two runs get one 200 and one 409 `already_claimed`. Answer and fail close before they write, so two answers write once.
- An answer is only taken for the caller's own request: every route reads the row with `agent = agent:<id>`, and an application has one agent (`ws_agent_save_check()`).
- A failed query is no empty queue: `db_items()` stops the request with "Query failed." (`pg_db_run()`).
- `instructions_version` is a hash of the whole text, and the brief's line builds it from the same text and base, so it changes whenever the text does; the push door's guide (`GET /workspace/agent-door`) is its own text, pointed to from the instructions.
- The emoji is checked (`ws_agent_emoji_problem()`, `ws_reaction_check()`) before the dry run; text goes through `ws_message_send_check()`.
- A claimed request silent for a day is closed as failed; an unclaimed one cancelled (`agent-request-closed-by-site.md`).

## What was left as designed?
- A request queued before its agent left the channel stays in the list: claim and brief answer 403, which tells the agent to close it with fail; else the day's expiry cancels it.
- The list has no cursor: open is the oldest 50, all the newest 50, `has_more` false; the agent reads again after working through them.
