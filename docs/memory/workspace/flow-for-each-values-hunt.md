---
name: flow-for-each-values-hunt
description: Bug hunt of the flow For each loop and value boxes (flow_loops.php, flow_values.php): what was fixed, what read clean, what was left
---

## What was read?
- `includes/workspace/flow_loops.php` whole; `flow_values.php` whole; the callers in `flow_runs.php` (`ws_flow_run_refresh()`, the box switch, `ws_flow_loop_effects_check()`), `steps.php` (`ws_step_run_values()`, box try), `flow_returns.php` (`ws_flow_return_value_rows()`), `ws_flow_walk()`; tests `workspace_flow_loops_test.php`, `workspace_flow_values_test.php`.

## What was fixed?
- A JSON object read as a list: `{}` (and `{}` at the path) gave a loop of no items that went on to its End box; it now fails with "The value the box reads is not a list." An object keyed 0, 1, … in order still reads as a list (`ws_flow_loop_items()`).
- A 20-digit id in a list item became `1.2345678901235E+19` in `item` and its fields: the list is decoded with `JSON_BIGINT_AS_STRING`.
- Box try of a value box read only inside a loop (against a run) gave an empty value: `ws_flow_loop_try_values()` now reads it at the last item its loop's body reached (`ws_flow_loop_pure_of()`), passing that loop to `ws_flow_loop_pass_values()` (new 5th argument).
- Box try of a For each box whose run gave an empty list value (an empty list cell) said "The run chosen gave no value for the list."; the run goes through 0 items, and the try now says "The list holds 0 items." (with a path it still says no value).
- `1e309` typed or a sum past a float gave the value `INF` (add, subtract, round, a constant): `ws_flow_typed_number()` gives null for a non-finite number and `ws_flow_derived_number()` writes ''.

## What read clean?
- The End box settles once (unique run/box/pass; the For each box reads as running until every item's body settled, a waiting approval or Wait box included); a failed or skipped body box settles its item and the End box counts it in failed; an empty list or count 0 goes straight to the End box.
- Pass numbers: loop and return-arrow boxes never share boxes, so passes never collide; a body box reads a returned box at its latest pass.
- Item and byte caps (50 items, 32 KB items, 16 KB End list: whole values, `>` the cap); count mode 1-50; dates on wall-clock parts (`gmmktime()`), so add_days crosses DST; derived rules on empty or non-numeric input give ''.

## What was left, and why?
- A body box retried after its loop's End box settled (the run still open behind it): the End box keeps its counts; re-settling it would re-run what follows, a product question.
- The effects cap counts written effects: a retried task box clears its effect and may open one more than 20 in a run; owner-only and rare.
- A count read from a value as `3.0` or `3,00` fails Repeat N times (whole digits only).
