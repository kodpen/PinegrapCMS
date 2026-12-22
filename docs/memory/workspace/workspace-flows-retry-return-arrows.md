---
name: workspace-flows-retry-return-arrows
description: A flow box tried again or skipped by hand on a later round of a return arrow (#17823): which skipped rows are taken back and at which pass, what Skip runs, why a run must not lose its first pass
---

## Which boxes are walked again?
- `ws_flow_loop_skipped_behind()` (`includes/workspace/flow_loops.php`) gives (box, pass) pairs; `ws_flow_step_mend()` deletes each at its own pass, only rows never run (`skipped`, `attempt = 0`).
- For a returned box at pass n after the first: the rows skipped behind it at pass n, and, when the box the arrow leaves is the box itself or among those, the rows skipped behind that one at pass 0, where the boxes after the loop are kept.
- Symptom before #17823: after "Try again" or "Skip" the run ended done and the boxes after the loop never ran.

## What is left alone?
- The boxes after the loop when the box the arrow leaves ran in that pass: its outcome chose them.
- A returned box that comes after the one the arrow leaves keeps its pass 0 row. Without it the first pass no longer counts as settled, no later pass is walked and the run stands still.
- The first pass: read at pass 0 alone, as outside a return arrow.

## What does Skip run?
- A skipped box is a branch not taken, as outside a return arrow. The boxes after the loop run only when the box the arrow leaves has another taken arrow in; in a single line of boxes they are skipped again and the run ends done.

## How is it tested?
- `tests/workspace_flow_returns_test.php` (`…tried_again_…`, `…skipped_…`); the API's dry run still lists box ids (`boxes_walked`).

Related: `workspace-flows-retry-skip.md`, `workspace-flows-return-arrows.md`.
