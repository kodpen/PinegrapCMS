---
name: bug-hunt-areas-flow-run-chain
description: Bug hunt of the flow run chain's inbox line and Add › Start a flow (flow_run_chain_notice.php, flow_run_cards.php), 2026-12-08, PR #14387: three fixed, read clean, left
---

## What was looked at?
- `includes/workspace/flow_run_chain_notice.php` and `includes/workspace/flow_run_cards.php` whole, with `tests/workspace_flow_run_chain_notice_test.php` and `tests/workspace_flow_run_cards_test.php`; read only: `ws_flow_run_start_check()`, `ws_flow_run_channel_check()`, `ws_flow_run_tell_owner()`, `ws_flow_chain_start()`, `ws_flows_list()`, the `ws_flow_list` and `ws_flow_run_start` panel actions, `ws_inbox_send_again()`.

## What was fixed in PR #14387?
- The root failing after a run it started had written the chain's line: the line opens the root, whose status already reads failed as it is told, so the plan saw a line already failed and pushed nothing. `ws_flow_chain_line_failed()` leaves out the run ending now.
- A new chain line began at `time()`, after the run's `finished_at`; when the second turned between them, that run dropped out of the count on every later update ("and 2 flows" for 3). `ws_flow_chain_line_since()` begins it at the run's end.
- Add › Start a flow, the "/" list and /flow left out a role-3 member's own manual flow (owner checked with `ws_can_schedule()`, staff only), though the canvas and the start check run it. `ws_flow_runnable_owner_ok()` asks what the start asks: any staff owner, a member's flow to its owner alone.

## What read clean?
- Root lookup (`chain_root`, the start-key walk, a swept parent), the fold rule, the tell choices, the count's `LIKE` on `chain_root` also when `app_id` follows it, the read-meanwhile path, the sentences; the card's post only for a run really started, its `ws_refs` row, the payload, the failed box, the reader's run access.

## What was left, and why?
- The member's cap of 20 starts an hour is not asked by the list: it changes by the minute and the start refuses with its sentence.
- The starter's name in the card's system line is not stripped of mark characters as the flow name is; names rarely hold them, left.
