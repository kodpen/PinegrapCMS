---
name: workspace-flows-return-arrows
description: Flow arrows that lead back (#15630): the back count on an arrow, what the graph check refuses (bad_return), the walk of the returned boxes at passes 1..n, values read at a pass
---

## Where is it?
- `includes/workspace/flow_returns.php`; tests `tests/workspace_flow_returns_test.php`. The canvas, the List view and the run view: `workspace-flows-return-arrow-canvas.md` (#15787).

## How is a return arrow kept?
- An arrow of the graph JSON with `back` = the most times it leads back (1 to `WS_FLOW_BACK_MAX`, 50). `ws_flow_graph_normalize()` keeps it as a number (a value that is no number as 0, for the check to name); `ws_flow_edge_back()` reads it, 0 for an arrow that leads on.
- Its returned boxes (`ws_flow_returns()`): those reached from the arrow's end over arrows that lead on, without going on from the box it leaves; that box is the only one leading out of them.

## What does the graph check refuse?
- `cycle`: a loop with no arrow that leads back on it (Kahn skips return arrows; they also order nothing for references).
- `bad_return` (`ws_flow_return_problems()`): a count not 1 to 50; an arrow whose end does not lead to its start; two return arrows sharing a box (also nested ones); a returned box that is a For each box, its End box or in its body (a return around a whole loop too, since a step's pass is one item or one return, never both); an arrow from outside into a returned box other than the arrow's end.

## How does a run walk it?
- `ws_flow_walk()` ignores return arrows, so a single walk (Try, `flow_trial.php`) goes through once.
- `ws_flow_loop_walk()` calls `ws_flow_return_walk()`: pass 0 walks with the graph; pass n+1 starts once every returned box of pass n settled and the leaving box ended done on the arrow's outcome with n < count; each pass is walked as its own graph (`ws_flow_return_frame()`), the arrow's end its start.
- While a pass is on its way or the arrow is taken, the leaving box reads as running for the boxes after it. Afterwards every returned box reads as its last pass left it: after the last return the arrow is not taken and the box's other arrows go on.
- A returned box failed at any pass fails the run (`ws_flow_loop_run_state()`; a For each body box still fails only its item). Tried again or skipped there: `workspace-flows-retry-return-arrows.md`.
- Steps are rows at pass n (UNIQUE run, node, pass), so effects keys carry the pass and `WS_FLOW_LOOP_EFFECTS_MAX` counts them with loop rows; `WS_FLOW_MAX_BOX_RUNS` caps the run.

## Which values does a box read?
- `ws_step_run_values()` reads every pass for a graph with return arrows and keeps `ws_flow_return_value_rows()`: a returned box at its latest pass, up to the reader's own when the same arrow returns over the reader; other boxes at pass 0 and the reader's pass.
