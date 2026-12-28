---
name: assistant-use-what-counts
description: What "Use by person" counts as a person's request and what it leaves out: proposals, wakes no person caused, an agent woken by the answer to its question (#21041)
---

## What does "Use by person" leave out?
- `ws_assistant_use_sql()` leaves a `ws_ai_requests` row out whole, tokens included, when no person asked:
  - a flow's assistant job (`assist_job_id > 0`), but not a rehearsal of the Site keeper's duty, which is the person's who started it;
  - a record change an application proposed by itself (`ws_proposal_where()`: agent `app:` or `oauth:` on no message);
  - a registry agent's request (`agent:`, `model:`, and `await:`, `mwait:` while it waits) without the mark `person` in `mcp_task_note` (`ws_agent_wake_cause()`): a scheduled wake, another agent's message, a flow's Ask an agent box.
- Before (#21041) these rows counted for `requested_by`, the application's owner: an owner who never asked had requests and a "Last question".

## How does an answer to an agent's question count?
- Its row is no request and no last question, but its tokens stay: the assistant goes on with what it was asked before, and the tokens are spent.
- It is known by its message: `ws_polls.message_id` (unique) with `agent_question = 1`. The state the row carries (`ai_state`) is emptied as the request ends, so it cannot be read there.

## What does it cost?
- 100,000 rows of two years, MariaDB, 2026-12-25: a week 2 ms, 30 days 8 ms, the range of `idx_status` kept, one key look-up of `ws_polls` a row.

## What still counts for a person who did not type it?
- A run of the Site keeper they asked for (`site-keeper-person.md`).
- The daily digest's run counts for the person it is asked as (`ws_digest_ai_asker_id()`).

Related: docs/memory/workspace/assistant-use-by-person.md. Tests: `tests/assistant_use_by_person_test.php`.
