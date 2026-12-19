---
name: workspace-channel-board-rules-archived
description: An archived channel's board rules (Automations): shown read-only, every change refused, not run when a task event comes, no new flow made a rule of it
---

## What is decided?
- Architect (2026-12-19, agent channel note 39): an archived channel's Automations are read-only and do not run (option A). The rules are shown; nothing changes them.

## What does the server do?
- `ws_board_rules_frozen()` (archived_at > 0). `ws_board_rule_set()` refuses every change first, 409 "This channel is archived: its automations cannot be changed.". `ws_board_rules_for()` answers `archived` and no column lines.
- Not run: `ws_events_start()` skips a flow when `ws_board_rule_stopped()` finds the event's channel archived and the start is a rule of it (narrowed to it, or narrowed to none at home in it; `ws_board_rule_start_stopped()`, pure). A flow narrowed to none at home elsewhere still starts.
- Flows: `ws_flow_save_check()` refuses a new graph or home whose board start makes the flow a rule of an archived channel (`ws_board_rule_graph_channels()`). Pause, resume, publish and delete in Flows stay open; the flow does not run there anyway.
- No Site API or MCP route reaches the rules; the API's flow saves go through `ws_flow_save_check()`.

## What does the screen draw?
- The drawer says "This channel is archived: its automations are shown here, do not run and cannot be changed.", draws every switch off-limits, asks no answer and offers no "Your own rule".
- Tests: `tests/workspace_channel_board_rules_archived_test.php`.

## What did not change?
- The week of a rule's counts still starts on Monday (another decision).
