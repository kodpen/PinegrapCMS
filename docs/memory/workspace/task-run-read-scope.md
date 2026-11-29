---
name: task-run-read-scope
description: What an assistant's run on a task reads and may answer once the task's channel no longer lets it be asked (#12500): the task block stays empty, Claude's answer 403
---

## What does a run on a task read?
- The task as the person who asked reads it (`ws_task_delegation_context()`: the asker must still see the task), its notes and the earlier runs; for Claude and the registry agents through the request's `task` block (`ws_api_claude_task_present()` in api_claude.php), for Pinegrap AI and an MCP alias through the engine's own briefing (ai.php, mcp_ask.php).

## And when the channel changed after the run began?
- The hand-over and a note check the channel only when the run starts. A channel can be switched off for the assistant, or shared with somebody outside the team (Claude and Pinegrap AI are never allowed there), while the run waits.
- Since #12500 the `task` block is empty then (`id` 0): `ws_task_run_may_read()` (delegation.php, pure) gives it only while the task is in no channel or its channel still lets the assistant be asked; a registry agent by its channel row (`ws_agent_task_problem()`, which also refuses a task that left its channel).
- Claude's answer on such a run is refused, 403 "Claude may not be asked in the channel of this task.", as its answer in a channel already was and as an agent's task answer already was (`ws_api_agent_task_answer()`). Claude gives the run up with /fail.
- Pinegrap AI's engine (ai.php) and an MCP alias (mcp_ask.php) already failed the run with the same sentence.

## Why?
- Before, the block carried the title, description and last ten notes of a task to an assistant the channel's managers had just shut out; only the channel id was held back.
- Test: `tests/workspace_delegation_test.php`.

Related: docs/memory/workspace/agent-tasks.md, docs/memory/workflow/bug-hunt-areas-task-delegation.md
