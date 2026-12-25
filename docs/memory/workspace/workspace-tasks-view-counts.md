---
name: workspace-tasks-view-counts
description: My Tasks' view counts (ws_tasks_view_counts(), one grouped query), the "Agent channels" switch with its count on four screens, and covers on My Tasks' Board (#17353)
---

## What count does each view of My Tasks carry?
- Every view but "My time" carries the count of what it would list with what the bar sets (the switch, "Filter", the search): Mine, Given by me, My departments, Everyone, and Deleted tasks. Before #17353 only the pressed view had one.
- The `ws_tasks` answer brings `view_counts` (view => count) and `agent_tasks`; `taskCounts()` in `workspace.js` writes them with `views.counts(map)` (`barViews()`: the segment's `.pg-seg-count` and "Name (n)" in the narrow bar's select). "My time" and "Deleted tasks" keep the last reading's counts.

## How are the counts read?
- `ws_tasks_view_counts()` (`includes/workspace/tasks.php`): one query grouped by channel, department, "given to me", "made by me" and "made by an application", with the list's own filters (`ws_tasks_filters_sql()`, shared with `ws_tasks_list()`); the label filter is read in SQL in both.
- The pure `ws_tasks_view_counts_tally()` decides each group as `ws_can_see_task()` does (made by or given to the reader; else the channel's read right, read once per channel; else the board holder or the department's lead) and applies each view's agent rule (`ws_tasks_agent_rule()`, Mine keeps the reader's own) and "Made by agents" (`ws_task_made_by_keeps()`, the pure twin of `ws_task_made_by_sql()`).
- Deleted tasks: `ws_task_bin_count()` (`includes/fn/ws_task_bin.php`), one grouped query: the reader's own binned tasks, and all of a channel's they manage; at most 200, as the view lists.
- Pinned by `tests/workspace_my_tasks_view_counts_test.php`.

## How many tasks does the list read?
- 500 at once (`WS_CHANNEL_BOARD_READ_LIMIT`), List and Board, the rest by "Show more" (`my-tasks-over-limit.md`); the views' counts are not capped. "Label" is a filter of that read (`ws_tasks_filters_sql()`), never picked out of the rows afterwards.

## How is the "Agent channels" switch drawn?
- `agentsSwitch()` in `workspace.js`: the bar's switch row (`formParts.switchRow()`, `.ws-plan-switch.ws-bar-agents`) as "Only me" and "Notes too"; on My Tasks, the Planning Board and the Work Calendar through `taskAgentsToggle()`, on the Decision Timeline with its own words. Before #17353 it was a `btn-text` button whose on state was a faint fill.
- Kept on the other three: `agents=1` in the address, the tooltip, its place in the bar, a `phone` part of `barFilter()`, shown once the reader may read an agent channel (`shown(channels)`) or while on. `away(true)` hides it in "My time" and "Deleted tasks".
- What it does on My Tasks (on at first): `my-tasks-agent-switch.md`.
- `count(n)` puts a quiet `.pg-seg-count` beside it, left out at zero: on My Tasks, `agent_tasks`, the agent channels' tasks the pressed view holds, the same with the switch on or off.

## Does My Tasks' Board show covers?
- Yes: `ws_tasks` with `layout=board` hands `ws_task_covers_map($viewer, $tasks)` to `ws_tasks_status_board()`, which puts them on with `ws_tasks_with_covers()`, as `ws_channel_board()` does; a picture the reader may not open gives none (`ws_task_covers_from_read()`, pure).
- "Show covers" is a switch row of My Tasks' "Filter" in the Board layout only, the same `ws-board-covers` choice as a channel's Board (`PGWsChannelBoard.covers()`). The List layout is unchanged.

Related: docs/memory/workspace/workspace-my-tasks-board.md, docs/memory/ui/workspace-screen-bar.md, docs/memory/workspace/workspace-task-files-cover.md
