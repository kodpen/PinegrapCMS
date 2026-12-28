---
name: board-timeline-hunt
description: A bug hunt of the Board tab's "Timeline" and of moving a task on it (dates and rows, by pointer and keys): what was fixed, what read clean, what was left
---

## What did the hunt read?
- `assets/js/workspace_board_timeline.js`, the holding and dropping of a card in `workspace_board_channel.js`, `includes/workspace/channel_board.php`, the actions `ws_task_place`, `ws_task_move`, `ws_task_save`.

Related: docs/memory/workspace/workspace-channel-board-timeline-moving.md, docs/memory/workspace/workspace-channel-board-timeline-rows.md
