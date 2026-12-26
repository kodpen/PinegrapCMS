---
name: workspace-api-tasks-scope
description: Which Workspace API reads need tasks:read for the tasks they carry (my-day, search, channel context, record refs, customer history, the channel board), and what they answer without it
---

## Which Workspace reads hand out tasks, and under which scope?
- Every read that carries tasks needs `tasks:read` for them; `workspace:read` alone opens channels, messages and notes, never the tasks filed there.
- GET /workspace/my-day: tasks, timer and plan items empty, `left_out` names `tasks:read`.
- GET /workspace/my-day also carries `questions` (five agent questions waiting for the person: poll `id`, `message_id`, `channel` {id, name, private}, `question` cut at 160, `asker` as WorkspaceMessageSender, `asked_at`) and `questions_count` (counted of `ws_agent_questions_for($viewer, 20)`, as Today) under `workspace:read` alone, like `read_receipts` and `written_to_me`: no `left_out` entry; Claude's application only in channels Claude may be asked in (#10145).
- GET /workspace/search: the tasks group is dropped (403 when only tasks were asked for).
- GET /workspace/channels/{id}/context: `open_tasks` empty and not read (`ws_api_channel_context_tasks()`), `left_out` names `tasks:read`.
- GET /workspace/refs: `tasks` (ids) empty.
- GET /workspace/channels/{id}/customer/history: `history_tasks` false (`workspace-customer-history.md`).
- GET /workspace/channels/{id}/board (`workspace.channels.board.get`): the route's scope is `tasks:read`, since its whole answer is the channel's tasks; a key with `workspace:read` alone gets 403. Until the bug hunt of the Workspace API's gaps and channel reads it asked for `workspace:read` and handed every card (title, assignees, dates, labels) to such a key.
- Not asked for the task of a request, in its `task` block and its brief: the application the request is addressed to is given it by the hand-over (`task-run-read-scope.md`).
- A task's tag in any text reads "Task #12" without `tasks:read`, and the briefs' list of open tasks is left out (`workspace-app-record-names.md`).

## Why does it matter for MCP?
- The channel context is the `channel_context` resource and is embedded by the `channel_summary` prompt; the refs route is the `record_refs` resource (`api/api-mcp-server.md`). An OAuth client or key granted `workspace:read` without `tasks:read` read every open task's title, assignees and due date of a channel through them until the bug-hunt PR on this branch (`bughunt-ws-context-tasks-scope`); the refs route listed task ids.

## What guards it?
- `tests/workspace_context_tasks_scope_test.php`: the gate reads nothing without the scope, the declaration matches the presenter, both routes ask for the scope.
