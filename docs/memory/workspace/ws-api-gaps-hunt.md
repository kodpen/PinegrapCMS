---
name: ws-api-gaps-hunt
description: Bug hunt of the Workspace API's channel reads, poll result and agent request routes (2026-12-11): board scope, brief and claim reach, lost races answering 409; what read clean and what was left
---

## Which area?
- `includes/workspace/api_channel_reads.php` (channel detail, files, board, activity, eras, export, `GET /workspace/polls/{id}` of AR7 #14926), `api_agent_requests.php` (list, claim, answer, fail, progress, brief, wake, report, feedback) and the parts of `agent_queue.php`, `agent_wake.php`, `assist_agents.php` and `delegation.php` they call.

## What was fixed?
- `GET /workspace/channels/{id}/board` asked for `workspace:read` and gave every task card to a key without `tasks:read`; its scope is now `tasks:read` (`workspace-api-tasks-scope.md`).
- An agent taken out of a channel still read `GET /workspace/agent-requests/{id}/brief` for any old request there (the channel's memory and decisions and the message as they are now) and could claim one, leaving its eye and "is working on it". Both now answer 403 (`ws_api_agent_request_reach_stop()`, `agent-discussion-reach.md`); fail still closes it.
- A task run's answer and a flow job's answer or fail that lost a race (a retried call, a second run, a Stop) answered 200 though nothing was closed; now 409 `closed`. `ws_assist_claude_answer()` and `ws_ai_finish_fail()` return whether they closed the request.

## What read clean?
- Poll result: found as the vote finds it, `ws_api_channel_or_404()` (Claude's channel limit included), voters left out twice for an anonymous poll, an earlier version read as kept.
- Channel detail, files, eras, activity, export: every read through `ws_api_channel_or_404()`; a direct message stays 404 for keys and connections; files leave out what the reader deleted for themselves; export counts discussions in its 5,000 limit.
- Agent routes: every request read through `ws_api_agent_request_or_404()` with the caller's own `agent:<id>` (another application gets 404); claim, channel answer and fail close with a conditional update before they write (#11742); progress writes over the state it checked.
- Error codes of these routes pass `php tools/check_api_schema.php`.

## What was left?
- `GET /workspace/agent-requests?status=all` still shows the asking message's current text for requests in a channel the agent was taken out of (`ws_api_claude_request_present()`); the open list holds such requests until the day's expiry.
- The agent request list answers at most 50 with `has_more` false: an agent with more open requests sees the rest once it closes the oldest.
- Claude's own answer and fail routes and `ws_ai_finish_fail()` write their line before the close: issue #14998.
