---
name: workflow-tables-type-change-flows
description: A Data table column's type change carries what flows typed for it (conditions, written values) in draft and versions, refuses what does not convert, asks a yes for run values (wtable_retype_flows.php)
---

## What happens to flows when a column changes its type?
- Before, a flow's "Rate is at least 500" stayed `500` when Rate turned from Number into Money, which reads it as 5.00, and "Add a row" wrote 12.50 for 1250 (issue #18899).
- `ws_wtable_column_retype()` converts them with the cells, by the same conversion and in the same transaction: the `where` of Read rows and of Read a row by conditions, the `cells` of Add a row and Change a row ("+3" keeps adding). Money into Number and other money decimals alike, the column form's decimals too.
- Architect (2026-12-23): no right on the flow is asked, since the store keeps what it means; it is never silent.

## Which versions?
- The draft (its `draft_rev` rises, so a canvas open on it answers `changed_meanwhile`), the live version and each version an open run follows; these refuse and are listed. Older versions convert as far as they go and refuse nothing.
- A version's graph is rewritten in place, not published again: open runs go on with it, `published_at` (the window of Read records) and the version numbers stay. `ws_flow_step_run()` reads the graph again for each box, since a job may be under way.
- Deleted flows are left out. Saved flow templates are not converted.

## What refuses, and what asks?
- Does not convert: `flows_not_converted`. Also a comparison the new type does not take, and "contains" between a text and a list (a part of a text is no item). A day alone on dates with a time has no text form.
- A value known only as the flow runs (`{{…}}`, a variable), and any box that reads the column's value (`cell_`, `sum_`, `avg_`, `min_`, `max_<id>`, a condition box included; `cell_<id>_text` only when the new type has none, [[workspace-flows-row-cell-written]]): named, `run_values_left` until `run_values` is true. Not asked where the figure means the same (fewer Number decimals, a date losing its time).
- Panel: the first send (`ask_flows`) stops with `flows_carried` whenever a flow is concerned; the column shows the new type, the flows and "Go on with the change" (`flows_seen`). With no flow it changes at once.
- API: `run_values` on `POST …/columns/{id}/type` and on `PATCH` of a column; the dry run answers `flows` and `run_values`.

## Who reads what in the list?
- Box and typed value: only whoever may edit the flow (`ws_wtable_retype_flow_shown()`, as `ws_step_where_masked()`).
- Architect (2026-12-23), a flow the person does not reach: carried, it is only counted ("Flows you cannot open: 2"; `flows_closed`, `run_values_closed` in the API); refusing, one line "A flow of <owner>" and no reason, an owner who has left said so, for a Manager to look at. The owner is not notified.

## Where is it kept?
- Rollup conditions use the same converter (`ws_wtable_retype_condition()`).
- One Site Log line a flow, after the commit, beside those of its publishing.

## What about the Data widget?
- Its Filter goes with the column too: `workflow-tables-type-change-widgets.md`.

Tests: `tests/workspace_wtable_retype_flows_test.php`.

Related: docs/memory/workspace/workflow-tables-column-type.md, docs/memory/workspace/workspace-flows-versions.md
