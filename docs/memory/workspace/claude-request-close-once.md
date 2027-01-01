---
name: claude-request-close-once
description: Claude's answer and fail routes and Pinegrap AI's in-site fail close the request before they write under it; a second call answers 409 closed (#14998)
---

## What do Claude's answer and fail routes do when sent twice?
- `POST /workspace/claude/requests/{id}/answer` and `/fail` close the request with `AND status IN ('queued', 'sent', 'running')`, after the dry-run stop; when no row changed they answer 409 `closed` and write nothing.
- A channel answer closes in the transaction that writes its message and its cards ([[agent-answer-with-close]]); a fail closes first, its reason in the same update, then writes the line.
- The same holds for an answer in a note and for "no answer needed" (`ws_api_claude_close_unanswered()`). A run on a task already closed once (`ws_task_delegation_answer()`).
- The agents' routes (`api_agent_requests.php`) work the same way since #11742.

## What if the channel reply cannot be written?
- The close is undone with it: the request stays as it was, and the call answers 422 on `text`, or 503 when the database failed. Task drafts, changes and page proposals stand with the reply or not at all.

## What does ws_ai_finish_fail() do now?
- It closes first and writes the reason line under the asking message only when this call closed it; it returns whether it did. Before, the line was written before the conditional close, so a fail racing an answer, a Cancel or another fail left a second line.
- The eye removal, the MCP pending-call drop and the flow step's `ws_step_agent_request_closed()` still run either way, as before; the task notice, the job failure and the Page Design Studio halt run only for the call that closed it.

## Why?
- A retried call after a timeout, or a second run, wrote two replies and both got 200; an answer racing a Cancel ended the request `answered` over it (#14998).
- Tests: `tests/workspace_claude_request_close_once_test.php`.
