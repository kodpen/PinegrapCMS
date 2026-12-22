---
name: workspace-flows-run-lists
description: Flow runs and a count's runs in the Flows canvas's side panel share one load, More, Try again and late-answer rule (loadRunList(), sideRunList() in workspace_flow.js); what each list keeps
---

## What do the two lists share?
- "Flow runs" (`runsSide()`, `state.runs`) and the runs of a count's pill (`countsSide()`, `state.counts.list`) read through `loadRunList()` and draw through `sideRunList()` in `assets/js/workspace_flow.js`.
- Until the first answer the panel says "Loading…" (`list.read`). Symptom: a pill pressed said "No such run now." while its runs were still on their way.
- A load that failed says "The runs could not be loaded." with the reason and Try again, and a toast. Try again repeats the same load (`list.more`): after an older page failed, the runs read stay listed and Try again stands in the More button's place, with the focus. Symptom: an older page of a count's runs that failed said nothing.
- `shown()`, given by each list, says whether the panel still shows that very list. The answer of a list replaced, closed, or covered by a run or a chosen box draws nothing, gives no toast and leaves the focus alone; a failure kept in the list is said once the list is back.

## What does each list keep?
- Its title, its words for no run, its rows' words (`row`), the look of its More button, and what stands around it: the filter line of Flow runs; the days, Close and "Open all in Flow runs" of a count.
- `loadRuns()` and `loadCountRuns()` name the request's own fields and the list's `shown()`.

## How is a third list added?
- An object `{ items: [], next: null, loading: false, error: '' }`, a load that calls `loadRunList()`, and a side that calls `sideRunList()` with its title (which needs an id and a `data-refocus`) and places the More button it gives back.

## Where is it tested?
- `test_workspace_flows_canvas_both_run_lists_share_load_more_and_retry` in `tests/workspace_flows_canvas_test.php` runs both lists through the same steps under Node.

Related: [[workspace-flows-run-view]], [[workspace-flows-counts-canvas]]
