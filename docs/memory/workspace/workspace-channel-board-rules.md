---
name: workspace-channel-board-rules
description: The rules of a channel's board on the server (BM4 #11567): the four ready rules, which flows are the rules, a rule made, published, resumed and paused, the gate, the panel actions
---

## Where is it?
- `includes/workspace/channel_board_rules.php`; tests `tests/workspace_channel_board_rules_test.php`. Drawn by `assets/js/workspace_board_channel.js` (the "Automations" part).
- Nothing is stored: no table, column or right. A rule is a flow.

## Which flows are the board's rules?
- A flow whose event start waits for `workspace.task.completed`, `workspace.task.status_changed`, `workspace.task.overdue` or `workspace.task.column_changed` (`ws_board_rule_events()`) narrowed to the channel, or narrowed to none in a flow whose home is the channel (`ws_board_rule_start()`).
- Every event start of the flow is looked at and the first that matches is the rule's start: a flow whose first start waits for another event but a later one for a task event of the channel is listed too; before that fix only the first event start was read and such a flow was missing from Automations.
- Read from the live version's graph, the draft only for a flow never published; drafts, live and paused flows, never binned (`ws_board_rule_flows()`, through `ws_flow_access()`); their shares are read in one query (`ws_flow_share_rows_prime()`), not one a flow.

## What are the ready rules?
- `ws_board_rule_templates()`: done_post (a done task written in the channel), overdue_remind (an overdue task written in the channel, "Remind its people in the channel"), waiting_approval (a move to Waiting asks for approval; asks who approves), done_next_task (a done task makes the next task in the channel, nobody on it; asks its title).
- The overdue rule posts in the channel: a notify box takes fixed people only, and the task's people already get the overdue reminder (`workspace-task-reminders.md`).
- A ready rule's flow has the start box id `board_<key>`; `ws_board_rule_key_of()` reads it back only while the start still waits for that rule's event and status. Two flows of one rule: the live one is the rule, the others are listed as flows of their own.

## What does turning a rule on or off do?
- `ws_board_rule_set()`: on makes a ready rule's flow (`ws_board_rule_make()`: `ws_flow_save()` with the answer, home the channel, name "Board: …") and publishes it (`ws_flow_publish()`); a paused rule is resumed on its version (`ws_flow_resume()`); a made rule's draft is published. Another flow of the channel is only resumed; one never published is refused ("Open this flow in Flows to publish it."). A flow deleted meanwhile: "There is no such rule." (`ws_board_rule_set_way()`).
- Making runs under a lock a channel and rule, the rules read again inside it: a double click makes one flow. Approvers are checked against the channel (`ws_approval_eligible()`) first; a just-made flow whose publish is refused is binned again, so the rule asks anew (`channel-board-rules-hunt.md`).
- Off pauses (`ws_flow_pause()`), never deletes. The flows' own checks decide (owner only, rights at publish), and their refusals come back as they are.

## Who may?
- `ws_board_rules_gate()`: `pg_flows_enabled()`, a public or private channel with a board that the person reads, and a flow builder on the staff (a role-3 member's flow has no home channel). Without it there is no "Automations" button.

## Which panel actions?
- `ws_channel_board_rules` (channel_id, runs) answers `ready`, `flows`, `on`, `lines`; with runs=1 also `ran` on each row and `runs`. `ws_channel_board_rule_set` (channel_id, key or flow_id, on, answer) sets one and answers the list with runs. A row: flow_id, name, status, on, owner, edit, when, column (done for a completed task, the status of a move, `stage:<id>` for a task that comes to an own column, '' for overdue).
- `ws_channel_board` answers `automations` (the gate) beside the board, in both views; the action adds it, `ws_channel_board()` does not.
- What the board draws of them: `workspace-channel-board-automations.md`.
