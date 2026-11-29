---
name: workspace-api-dry-run
description: Every Workspace write in the external API takes X-Dry-Run; the panel's *_check() functions it runs, what each rehearsal answers, and the test that keeps new writes rehearsable
---

## What does a rehearsal do on the Workspace endpoints?
- Every POST/PATCH/DELETE route in `includes/workspace/api.php` (and the Claude queue in `api_claude.php`) carries `'dry_run' => true` since PR #481. With `X-Dry-Run: true` or `?dry_run=true` the handler runs the same checks as the real call and answers `200 {"dry_run": true, "would": ..., "resource": ..., "detail": {...}}`; nothing is written. A refusal is the real refusal (same status, code and field).
- The flag also adds the OpenAPI `X-Dry-Run`/`dry_run` parameters and the 200 `DryRun` answer, the console's "Can be rehearsed" line and the MCP tool's `dry_run` argument. No new scope, no new tool.
- Before #481 these 16 routes answered `400 dry_run_unsupported`: tasks create/update/complete, delegate and delegate/stop, recurrence set/end, notes create/update, plan items create/update, changes apply/dismiss, Claude requests claim/answer/fail.

## How is a write made rehearsable?
- The panel function's checks move into a `*_check()` function and the real function calls it first, so the panel and both API calls meet one set of refusals: `ws_task_create_check()`, `ws_task_update_check()`, `ws_task_set_status_check()` (tasks.php), `ws_recurrence_save_check()`, `ws_recurrence_end_check()`, `ws_note_save_check()`, `ws_event_save_check()` (plan items, schedule.php), `ws_task_delegate_check()`, `ws_task_delegation_run_check()`, `ws_task_delegation_stop_check()`, `ws_change_apply_check()`, `ws_change_apply_record_check()`, `ws_change_dismiss_check()`, `ws_scheduled_set_status_check()` (scheduled actions' pause and cancel), `ws_template_apply_check()` (templates.php; before #7251 its rehearsal answered `applied` where the real call answered 422). Earlier ones: `ws_message_send_check()`, `ws_upload_check()`, `ws_reaction_check()`, `ws_ack_set_check()`, `ws_approval_decide_check()`, `ws_task_note_add_check()`; `grep -n "^function ws_.*_check(" includes/workspace/*.php` lists them all. General rule: `api-dry-run.md`.
- A file rehearsal writes nothing to disk: `ws_upload_inspect()` looks at the bytes in memory. A side effect that closes an expired record (a poll, an approval request) is skipped in a rehearsal.
- The handler calls the check, then `api_dry_run_stop()`, then the write. `test_ws_api_every_write_rehearses` fails for a new write route without the flag; `test_ws_api_rehearsal_stops_before_the_write` checks the order.

## Which rehearsals have a catch?
- Change apply: a proposal for one record is laid against the record as it is now (`409 stale` when it moved, but the proposal is NOT marked stale as the real call does). A call of an MCP server's tool and a change to many records (`bulk`) are only checked up to taking the proposal; what they meet while running is not rehearsed.
- Claude answer: rehearsed in all four places (editor, note, task run, channel); the channel answer runs `ws_message_send_check()`. Claim, answer and fail stay for Claude's application only.
- Change proposal (`workspace-change-proposals.md`): every check runs, the read scopes and the hourly limit included; nothing is posted, no request or card is kept.
- Delegate: the run checks (assistant switched on, one run per task, per-person limit) run in the rehearsal; Claude is not fired.
- Delegate stop: `ws_task_delegation_stop_check($viewer, $task, $undelegate)`; the run's asker may stop it, only an editor takes the task back (`ws_task_delegation_stop_problem()`). The API's stop rehearsal passes `take_back` too since #12500: before, it answered `stopped` where the real call answered 403.
- Task create detail carries `warnings` (capacity, department), so a client can show them before creating.

**Why:** an integration or an assistant can try a Workspace write without leaving a task, note or decision behind (queue item q14).
