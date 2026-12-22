---
name: workspace-flows-canvas-harness-step
description: What the flow canvas's browser harness page must bring along so a change of the screen does not leave it behind (#17863): scripts, look classes, texts; the PHP test that tells in CI
---

## What keeps it in step?
- The page must bring every script whose globals the screen calls without testing for them: `pgToast()` moved the notices into `backend.src.js` and 6 scenarios stopped (#17863). `tests/workspace_flows_harness_page_test.php` tells in CI; `software_backend_user = false` keeps the panel's background calls unsent.
- `flows_canvas_page.js` reads the look's classes: a toast's tone from `pg-toast-<variant>`, the Problems button's words without its `aria-hidden` count. A new field of the graph (`leave`) goes into the "New flow" scenario.
- Run it after a change of the canvas, its bar or `toast()`, `ask()` in `workspace.js`; CI does not.
- A bundle the flows screen adds goes into `SCREEN_BUNDLES`, in order (`pg_graph_canvas.min.js` before `workspace_flow.min.js`). Scenarios find controls by their texts (`h.t()`) or `{ label }`, the `pgc-` and `wsf-` classes, `data-node`, `data-edge` and `data-refocus`; a refactor that renames them changes the scenarios with it.
