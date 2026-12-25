---
name: workspace-flows-start-gone
description: A live flow whose start names a deleted record (form, contact group, table, column, channel, board column): Problems, the Flows list's mark, one bell line, the Recycle Bin (#19187)
---

## What does a flow do when the form it starts on is deleted?
- It stays Live and never starts (architect, 2026-12-24): nothing is paused. The canvas names it under Problems (code `start_gone`), so Publish refuses the draft until another record is chosen; the Flows list says it under How it starts; its owner gets one bell line.
- Before, only "a form that is gone" in How it starts said it.
- The same for a contact group, a data table, a table's column, a channel and a board column: `ws_flow_start_records()` reads them from the start's rule, `ws_flow_start_record_state()` looks (`includes/workspace/flow_start_gone.php`). A read that failed is no "gone".

## And when the record can come back?
- A form in the Recycle Bin or a table among the deleted tables is `binned`: a warning on the canvas, not a problem, and words that say it starts again once restored. A folder carried into the bin takes its forms with it (`pg_recycle_page_binned()`).

## When is the owner told, and how often?
- `workspace_recurring_job.php` looks once an hour (`ws_flow_starts_gone_look()`); told once for each record and state, so a binned form deleted later is a second line. A record that comes back is forgotten; a paused flow is told of once it is resumed.
- What was told is one `config_text` row, `workspace_flow_starts_gone` (`at`, `flows`: flow id => `form:12:gone`), claimed before anybody is told, so two jobs tell once.
- The line is the one a missed start writes (`ws_flow_start_missed()`): none where the start box's choice is to tell nothing.
- An owner who left the team or whose account is disabled: whoever may edit the flow (`ws_flow_starts_gone_people()`).

## What is not looked at?
- An archived channel, and records other boxes name (a table a box writes to): those boxes fail with their own reason.

Tests: `tests/workspace_flows_upkeep_test.php`.

Related: docs/memory/workspace/workspace-flows-anchors.md, docs/memory/workspace/flows-a-year-hunt.md
