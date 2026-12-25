---
name: workflow-tables-choice-removal
description: A status choice taken away from a Data table's column asks which choice its rows take; rows, deleted rows, flow conditions and Data widget Filters follow in one transaction (wtable_choices.php)
---

## What happens to the rows of a choice that is removed?
- Architect (2026-12-23, #18896; PR #19760): the save asks which choice they take, "Leave empty" included, and says how many rows move. Over the API and MCP a removal without a target is refused with the count; an explicit empty target is "Leave empty". Before, a held choice could not be removed at all.
- It is a type change from status to status: `ws_wtable_options_convert_cells()` sends a removal to `ws_wtable_column_retype()`. One transaction, deleted rows too, each changed row's revision moved on, no row event. There is no undo, as for a type change.
- Rows and choices are read again inside it, locked: a row that took the choice meanwhile is counted, a choice a colleague added meanwhile is asked about.

## What is a removal?
- A key that is no longer among the choices (`ws_wtable_choices_removed()`). Another label under the same key is a rename; in the form, a label changed on its own line while the number of lines stays (`ws_wtable_screen_status_choices()`).
- A choice only deleted rows hold is asked about as well: a restore would bring it back.
- A choice no row holds goes without a question.
- Only the Status type has choices, one a cell; no column can be made required.

## Which targets are taken?
- Each removed choice has its own, a choice the column keeps or gets in the same save; one that goes too is `choice_target_unknown` (`ws_wtable_choice_moves()`).

## What follows the rows?
- What a type change converts: conditions and written values of flows, rollup conditions, a Data widget's Filter. "Is" a choice left empty becomes "is empty", "is not" becomes "is not empty" (`ws_wtable_choice_condition()`).
- What names a choice no row held and nobody gave a target is left as it is and told: `left` in the lists, `flows_left` and `pages_left` in the dry run. The widget then draws nothing until its Filter is changed.
- A condition broken before (a key the column did not have) refuses nothing.
- Not followed: a fixed value of the site access (`data-site-fixed-stale.md` tells it), a choice typed in a flow's Condition box; the flow is named, and over the API `run_values` is asked, as for a type change.

## Where is it asked?
- The Columns drawer: a dialog over it (`ws_wtable_choice_question_html()`) with one list a choice, no answer chosen beforehand, and the flows and pages that name one, so one answer settles all. Closed, "Choose for the rows" under the column opens it again. It is opened by `pgUI.dialog.show()`: `data-bs-toggle="dialog"` inside a drawer takes the drawer away.
- API `PATCH …/columns/{id}`: `choice_targets` (removed key => key or null); without it 409 `choices_held` with keys and counts, a wrong target 422. The dry run gives the number of rows in `cells`.

Tests: `tests/workspace_wtable_choice_removal_test.php`, `tests/workspace_wtable_year_test.php`.

Related: docs/memory/workspace/workflow-tables-column-type.md, docs/memory/workspace/workflow-tables-type-change-flows.md, docs/memory/workspace/workflow-tables-type-change-widgets.md
