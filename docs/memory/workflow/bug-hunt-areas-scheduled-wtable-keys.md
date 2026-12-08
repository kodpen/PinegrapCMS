---
name: bug-hunt-areas-scheduled-wtable-keys
description: Bug hunt of scheduled actions turned into flows and workflow table keys, 2026-12-08: no product fault fixed, bug #14457 opened, one stale memory line corrected
---

## What was looked at?
- `includes/workspace/scheduled_convert.php` whole: the batch (`ws_scheduled_convert_due()`), the drawing as the creator sees it, the run lock, the flow and version written, the anchor row (rules kept to the "when", action `{type: flow}`, follow-ups emptied, undone when the row got a flow meanwhile), the Site Log line, Duplicate (`ws_scheduled_flow_copy()`) and Edit (`ws_scheduled_flow_edit()`).
- Read beside it: `ws_flow_graph_from_scheduled()` (flow_templates.php), the one-"when" rule of `ws_scheduled_input()` (so `ws_scheduled_convert_rules()` and the drawing's start box always agree), `ws_flow_anchor_sync()`, the card actions in actions.php.
- `includes/workspace/wtable_keys.php` whole: types, `ws_wtable_key_value()` (text through `ws_fold()`, number by value, -0 as 0), faults and refusal, `ws_wtable_key_clash()`, `ws_wtable_row_keyed()`, the lock; and its callers: column key check (wtables.php), row create/update (wtable_rows.php), bin restore, import and its dry run.
- Tests run green: `workspace_wtable_keys`, `workspace_scheduled_convert`, `workspace_flow_from_scheduled`.

## What was found and fixed?
- No product fault in the two files. Memory: `workspace/workflow-table-key-column.md` said the import's dry run counts every file row as an add; it counts a held key as `updated` and refuses an empty key.

## What was left, and why?
- Bug #14457: a scheduled action the conversion refuses is drawn again on every driver pass (each Workspace screen load, job run), and from 200 refused rows on, later rows are never reached (`ORDER BY id LIMIT 200`). Telling a refused row apart needs a marker column or a behaviour change, so it is a decision, not a hunt fix.
- Every row write on a keyed table reads all the table's rows (`ws_wtable_key_rows()`), so an import of thousands of rows into a keyed table does that once a row. About 10 ms of decoding per 5,000 rows measured, plus the transfer; not changed without a measured timeout.
- Making a column the key (`ws_wtable_column_key_check()`) runs outside the table's key lock, so a row added at that moment can repeat a value. Tiny window; wtables.php was outside this hunt's files.
