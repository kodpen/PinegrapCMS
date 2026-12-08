---
name: bug-hunt-areas-board-timeline
description: The bug hunt in the Board tab's "Timeline" view (2026-12-08): what each fault was, what was read clean, what is left
---

## Which area was it?
- `assets/js/workspace_board_timeline.js` (rows, bars, scales, "No date", the phone list, moving a bar) and the PHP that feeds it (`ws_channel_board()` by status, `ws_channel_board_with_links()`, `ws_task_move`, `ws_task_save`), with `tests/workspace_board_timeline_test.php`.

## What was fixed?
- Under way.

Related: docs/memory/workspace/workspace-channel-board-timeline.md, docs/memory/workspace/workspace-channel-board-timeline-moving.md
