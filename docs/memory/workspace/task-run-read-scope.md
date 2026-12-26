---
name: task-run-read-scope
description: What a request on a task gives the assistant it is addressed to: the task block and the brief by one function, ws_task_run_given(), without tasks:read, while the request is open (#12500)
---

## Who reads the task of a request?
- Architect (2026-12-25): handing a task over is the permission, for that task and that application only. The application the request is addressed to reads the task in the request's `task` block as in its brief, without tasks:read; every other application needs the scope. A task only asked about, not handed over, follows the same function.
- The task as the person who asked reads it, its notes and the earlier runs. A tag in its words still names a record by the application's scopes (`workspace-app-record-names.md`).

## Under which conditions?
- The request is open (queued, sent, running): a finished, failed or stopped one gives the task to nobody.
- The person who asked still sees the task.
- The task is in no channel, or its channel still lets the assistant be asked. A registry agent takes only a task of a channel whose row allows it (`ws_agent_task_problem()`), so none in no channel.
- When one fails, the block is empty (`id` 0) and the brief says nothing of the task: 409 `closed`, or 403 to an agent whose channel no longer allows it.

## Which function answers it?
- `ws_task_run_given($asker, $row)` (delegation.php): `context` (`ws_task_delegation_context()`) or null, and `error` with the reason. The channel rule in it is `ws_task_run_may_read()` (pure).
- Asked by the block (`ws_api_claude_task_present()`), an agent's brief (`ws_agent_brief()`) and Claude's (`ws_ai_briefing()` for `claude`). A new door that gives a request's task asks it too.
- Whose request it is, the doors decide: an agent reads its own requests (`ws_api_agent_request_or_404()`), and a run on a task is the routine's, never a connection's (`ws_claude_request_holder()`).

## Does the brief send the agent to the task's route?
- Only with tasks:read: "Read it whole with GET /workspace/tasks/{id}." is left out for an agent without the scope, which the route refuses (`ws_agent_brief_task_lines()`).

## And an answer?
- Claude's answer on a task whose channel no longer lets it be asked is refused, 403 "Claude may not be asked in the channel of this task."; an agent's likewise (`ws_api_agent_task_answer()`). The run is given up with /fail.
- Pinegrap AI's engine (ai.php) and an MCP alias (mcp_ask.php) are the site itself, with no scopes: they fail the run with the same sentence.

## Tests?
- `tests/workspace_answers_record_names_test.php`: the block and the brief side by side, a row for each condition, for an agent and for Claude. `tests/workspace_delegation_test.php`: the channel rule.

Related: docs/memory/workspace/agent-tasks.md
