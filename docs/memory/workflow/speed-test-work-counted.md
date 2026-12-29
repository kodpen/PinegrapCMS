---
name: speed-test-work-counted
description: A speed test that does not depend on the machine: pg_test_work_js() counts what a script runs under Node, pg_test_cpu_weight() weighs PHP against a fixed piece of work; which limit to give
---

## How does a test assert that a script is not slow, on any machine?
- By its work, not its time: `pg_test_work_js()` (`tests/helpers/js_work.php`) goes at the top of the Node script and gives `pgWork(fn)` → `{ blocks, elements }`. `blocks` is how often V8 ran each block of that file (precise coverage, through Node's `inspector`), `elements` the length of the typed arrays made meanwhile. The product's script is not changed.
- The figures are the same on every run, idle or with three busy processes a processor (2026-12-29, Node 22), where 300 routes took 28 to 91 ms.
- It stands before the script under test: code compiled earlier is counted in part only.
- Not seen: time inside the engine (a long `slice()`, `sort()`, `JSON`, a regular expression) and waiting.

## And PHP code?
- `pg_test_cpu_weight($run)` (`tests/helpers/cpu_weight.php`): the CPU time of `$run` as a multiple of a fixed piece of work done in turn with it, the fastest of five each. 5000 row sums weighed 2.0 to 2.3 idle and loaded, 115 with every row visited; in wall clock time they took 0.03 to 0.23 s.
- `pg_test_cpu_seconds()` there is the CPU time alone (`unit-test-time-limit.md`).

## What limit does it get?
- Counted: about twice what the code does now, that figure in a comment beside it. Weighed: about five times. Make the code slow on purpose and see the test fail before the limit is kept.
- Used by `test_graph_canvas_route` (its 100 ms failed a PR that touched no canvas file, 108 ms on a busy runner, #23200), `test_office_formula_twin_running_total_in_time` and `test_office_edit_formula_results_by_area`.

Related: docs/memory/workflow/unit-test-time-limit.md, docs/memory/ui/graph-canvas-core-routing.md
