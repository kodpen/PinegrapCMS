---
name: automation-flows-bell
description: The bell with the Workspace off (#9288): the inbox lines flows, mail and Data write show and wake devices (#16047); no other Workspace line
---

## Which Workspace lines does the bell show with the Workspace off?
- The lines a flow writes, `pg_notification_flow_kinds()` (`includes/notifications.php`): `flow_finished` (a run of one's flow ended or failed, for its owner), `scheduled_notice` (Let people know) and `flow_shared` (a flow shared with one, opening the Flows screen), `flow_taken_over` (it got a new owner); mail's (`mail-workspace-off.md`); Data's, `pg_notification_data_kinds()`: `wtable_shared` (a table shared with one, opening Data's Shared with me). Every other Workspace row stays hidden.
- Before #16029 a flow or a table shared with one was written to the inbox but hidden from the bell with the Workspace off.
- The ladder `pg_notification_visible()` asks `pg_notification_off_line($target, $reference_id)`: one read per person per request of their `ws_inbox` ids of `pg_notification_off_kinds()`, the flows' kinds while `pg_flows_enabled()`, mail's while `ws_mail_on()` (`mail-workspace-off.md`), Data's while `pg_data_enabled()`.
- With the Workspace on or off the ladder also asks `pg_notification_ws_line_open()`: the line must still be the person's to see (`ws_inbox_row_visible()`), else the row is left out of the list, the badge and the device banners; a line that is gone keeps the row (#11438).
- `pg_notification_ladder_columns()` carries `reference_id` beside `target_user_id`, so marking one read and Delete All Notifications see the same rows the list draws.

## How is such a row drawn and read?
- `pg_notification_display()` describes a Workspace row while the Workspace is on, flows run, mail is on or Data is on (`pg_notification_off_lines_on()`, `ws_bell_describe()`): a run's line opens it on the Flows screen (`workspace_flows.php?flow=…&run=…`, open with the Workspace off), and a failed run keeps Try again (`ws_flow_step_mend` is a Flows action).
- A Let people know line opens nothing with the Workspace off (`ws_inbox_describe()` gives no url, `workspace.php` is shut): the endpoint gives it no button, the title is plain text and Mark as read reads it.
- Read in the bell is read in the inbox too (`pg_notification_mark_read()`), with the Workspace on or flows running, so GET /workspace/inbox and the bell agree.

## Does such a line wake a device?
- Yes (#16047, PR #16071): the sender asks the bell's kinds, `ws_push_still_relevant()` → `pg_notification_ws_kind_through_now()` (`pg_notification_off_kinds_now()`, the list `pg_notification_off_line()` reads); before, `pg_push_queue_still_relevant()` dropped every `ws` row with the Workspace off. A channel's line stays silent; quiet hours hold (`pg_panel_push_pending()`), the "still relevant" check too.
- The banner's tap opens the bell row's url (the run, Data's Shared with me; nothing for Let people know). The switch: the bell's foot, "Notifications on this device".

## Why?
- Architect (2026-11-13, `automation-flows-decisions.md`): a box that acts where nobody can look is not offered; Let people know is the one a shop without the Workspace needs (an order came), so it came back with the bell. `notify` left `ws_flow_kinds_workspace()` (`automation-flows-workspace-boxes.md`).

## Which test guards it?
- `tests/automation_flows_bell_test.php`: the kinds (Data's in `tests/data_tables_gate_test.php`), the ladder without flow tables, the wiring, notify off the list, the sender's gate; `tests/automation_flows_gate_test.php` lists notify among the kinds that run.
