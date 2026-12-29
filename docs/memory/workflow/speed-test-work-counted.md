---
name: speed-test-work-counted
description: A speed test of JavaScript that does not depend on the machine: pg_test_work_js() counts the blocks V8 runs and the typed array elements made, instead of milliseconds
---

## How does a test assert that a script is not slow, on any machine?
- By its work, not by its time: `pg_test_work_js()` (`tests/helpers/js_work.php`) goes at the top of the Node script and gives `pgWork(fn)` → `{ blocks, elements }`. `blocks` is how often V8 ran each block of that script file (its precise coverage, through Node's `inspector`), `elements` the length of the typed arrays made meanwhile. The product's script is not changed.
- The same figures come out on every run, idle or with three busy processes a processor (measured 2026-12-29 on Node 22), where wall clock time went up by half and more.
- It stands before the script under test: blocks of code compiled earlier are counted in part only.
- Not seen: time spent inside the engine (a long `slice()`, `sort()`, `JSON`, a regular expression) and waiting. A test of those weighs CPU time (`unit-test-time-limit.md`).

## What limit does it get?
- About twice what the code does now, written beside the figure of the day, so an ordinary change passes and a lost cache or guess fails.
- First use: `test_graph_canvas_route`, 300 routes of a redraw. Its 100 ms of wall clock time failed a PR that touched no canvas file (108 ms on a busy runner, #23200).

Related: docs/memory/workflow/unit-test-time-limit.md, docs/memory/ui/graph-canvas-core-routing.md
