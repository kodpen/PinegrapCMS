---
name: flows-more
description: Plan (owner 2026-12-15): Flows takes what its redraw left out: top to bottom layout, flow variables, return arrows, e-mail opens and clicks, a split's winner; the API audited; the steps
priority: 6
---

## What is it for?
- Owner (2026-12-15, agent channel message 2447): "5 - akış özellikleri hepsi ok. ilk üçü de ok, olabiliyorsa sorun yok ama api tarafı da denetlenmeli" (`workflow/decisions-made-product-237.md`).
- It opens what `workspace/workspace-flows-editor-decisions.md` lists under "What was left out?". The screens and the rules of each part: `flows-more-screens.md`.

## What stays?
- Every rule of the redraw but that list: the rail and the card, one filled button, the List view first under 768 px, new parts as patterns on Design examples.
- The run's limits: 200 boxes a run, `WS_FLOW_MAX_BOX_RUNS`, the side-effect cap, the 5-minute floor of a schedule (`workflow/decisions-made-product-30.md`).
- No schema but the variables' table, asked of the owner (below). A step that needs another column or table stops and asks.

## Steps (claim as `[plan:flows-more] FX<n> — <topic>`)
Canvas steps (FX1, FX2, FX3, FX5, FX7) change one screen and go one after another; FX4 and FX6 touch no screen and may run beside them.

- FX1 (M) Top to bottom: the layout choice in the canvas tools, kept in the graph JSON; Tidy up (`ws_flow_tidy()`), the arrows' ends, the "+" on an arrow and the add list follow it. Screen check: both layouts, a For each body, a Split, dark and light, 360 px.

- FX2 (M) after FX1: opens and clicks of a sent e-mail in the Counts view, under its Send an e-mail box. If a flow's e-mails are not counted today, the step stops and asks.

- FX3 (M) after FX2: a split's winner, counted on reading from the first runs of each arm; nothing stored.

- FX4 (M, schema) Variables, the store: the table, the pure helpers (declare, read, set, add; the add is one UPDATE), the routes, the graph check for a reference to a variable not declared. Tests red first; the step rerun twice.

- FX5 (M) after FX3 and FX4: variables on the editor: the Variables card, the "Set a variable" box, the values offered to every box, Try writes nothing.

- FX6 (M) Arrows that lead back, the walk: `ws_flow_graph_check()` lets a loop through when exactly one of its arrows is a counted return; `ws_flow_walk()` starts the returned boxes at the next pass. Pure, tests red first; nothing on screen.

- FX7 (M) after FX5 and FX6: the return arrow on the canvas, in the List view and in the run view.

- FX8 (M) after FX7: the Site API and MCP audited: every new graph key, box kind and arrow setting and the variables through the flow routes, the draft patch, the templates, the assistant's catalogue (`propose_flow`), the OpenAPI document and the MCP tool budget; each flow tool called once on a sandbox through `mcp.php`. What it finds is fixed in the step, or opened as a `bug` issue when it is another screen's.

- FX9 (S) after FX8: Close-out, by the architect: `workspace-flows-editor-decisions.md` and `workspace-flows-overview.md` corrected, the `[NEW]` line named, this plan's files deleted.

## Open questions (asked when the step is claimed)
- FX4: the table for a flow's variables, asked of the owner on 2026-12-15.
