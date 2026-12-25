---
name: workspace-flows-runs-again
description: Flow runs names the contact and filters All, Open, Failed; "Try the failed ones again" for a box and a range of days: the question, portions, room for new starts, API and MCP (#19188)
---

## How is one customer's run found?
- Each row of Flow runs names the contact the run is about (`ws_flow_runs_about()`, only contacts the reader may open); the filters All, Open and Failed send `status` to `ws_flow_runs_list`.
- "No run in the last 30 days", with the day of the last start where the anchor knows it, stands where a flow's runs were swept; "Not run yet" only where it is known (`ws_flow_no_run_text()`, #19186).

## How are hundreds of failed runs tried again?
- "Try the failed ones again" under the Failed filter and in a box's failed count, for the flow's owner only: one box, a first and a last day (site's time zone). It asks first, says how many, and what doing the box twice may do by its kind (`ws_flow_again_warning()`: sends, calls a service, writes a record, opens a task).
- `ws_flow_runs_again()` (`includes/workspace/flow_runs_again.php`) runs nothing: each box goes failed → waiting, keyed `again:<until>`, 20 a minute; the job makes it ready at its turn (`ws_flow_again_recheck()`), taking back the boxes skipped behind it. No schema.
- At most 400 runs of the flow are open afterwards (`WS_FLOW_AGAIN_OPEN`), below the 500 at which a flow starts nothing new; the answer says how many stay failed for now.
- Two clicks at once: each box is taken by one (`AND status = 'failed'`). A run cancelled meanwhile lets its box go.

## And over the API?
- `POST /workspace/flows/{id}/boxes/{node}/retry-failed` (`from`, `to`), `workspace.flow_runs.retry_failed`; the dry run answers `runs`, `left`, `minutes` and `warning`.
- Architect (2026-12-24): offered to MCP clients, unlike the retry of one run. The site's own assistants are refused with 403, as there.

Tests: `tests/workspace_flows_upkeep_test.php`.

Related: docs/memory/workspace/workspace-flows-retry-skip.md, docs/memory/workspace/workspace-flows-run-lists.md, docs/memory/workspace/workspace-flows-counts.md
