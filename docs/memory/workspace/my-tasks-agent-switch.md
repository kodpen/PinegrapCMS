---
name: my-tasks-agent-switch
description: My Tasks' "Agent channels" switch, on at first and kept in ws-tasks-agents (mode include or out), and the toast with "Open it" for a task just made that the list leaves out (#17868)
---

## What does the switch do on My Tasks?
- On at first: `ws_tasks` gets `agent_channels: include`, the agent channels' tasks stand with the rest. Switched off it sends `out`, which leaves them out of every view, "Mine" too (`ws_tasks_agent_rule()` lets "Mine" keep them under `''`). Kept per browser in `localStorage` `ws-tasks-agents` (`on`/`off`, `PGWsMyTasksBoard.agents()`).
- `agents=1` in the address opens the screen with them shown; a press takes it out of the address, or a reload would switch it on again. Off, the switch stays in the bar even when the reader may read no agent channel any more (`placeAgents()`). `tests/workspace_my_tasks_board_first_test.php`.

## What when a task just made is not in the list?
- The toast "The task was created." waits for the list (`tellMade()` in `startTasks()`) and carries "Open it" when a filter, the search or the view leaves the task out. The drawer's `save()` leaves the toast to an `onSaved` marked `saysMade` and hands it `made` as second argument; every other opener gets the plain toast at once.

Related: docs/memory/workspace/workspace-tasks-view-counts.md, docs/memory/workspace/agent-channel-readers.md
