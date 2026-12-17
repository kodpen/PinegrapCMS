---
name: look-design-examples-flows
description: The Flows editor's later parts on Design examples (#16033): the layout control, a return arrow and its count row, top to bottom in a run with the pass pill, the Variables group
module: look_examples
---

## Which Flows editor parts does Design examples draw?
- "Canvas tools": the wide strip has the layout control after Tidy (`.pg-seg.pg-seg-icons.wsf-layout`, "Left to right" pressed, "Top to bottom"); the narrow strip's More has the checked row "Top to bottom" before Map, as `layoutChoice()` and the strip's More list draw them.
- After "Add list", in this order: "Return arrow", "Top to bottom", "Flow variables"; then "Try the flow" and "Counts".

## What does each show?
- "Return arrow" (`pg_look_examples_flow_return_pattern()`): left to right, Send an e-mail → Condition "Paid?" → Task; No leads back, dashed under the boxes (`.pgc-edge-dashed.wsf-edge-back`), pill "No · ↺ 3"; under it the arrow form's sentence and its count row (`.wsf-back-row`, "At most [3] times"). `workspace/workspace-flows-return-arrow-canvas.md`.
- "Top to bottom" (`pg_look_examples_flow_down_pattern()`): the same flow in rows in a run (`.wsf-run-view`, stage `.wsf-down`): ports on head and foot, the return beside the boxes on the right, each returned box's state badge and pass pill "2 of 4" (`.pg-pill.wsf-run-pass`), the last box "Not reached yet". `workspace/workspace-flows-layout-down.md`.
- "Flow variables" (`pg_look_examples_flow_variables_pattern()`): the name's window's group in its `.wsf-pop` (320 px, placed in the flow of the page): a stored number with "Now 12 · when · who", pencil and ×; a text not held by the live version with "Starts at — when the flow is published" and × only; the add row and its help. `workspace/workspace-flows-set-variable-box.md`.

## How are they drawn?
- Still markup copied from `workspace_flow.js`, no new CSS: `pg_look_examples_flow_card()` (the box, also used by "Flow box"), `pg_look_examples_flow_arrow()` (line and pill, `edgePill()`), `pg_look_examples_flow_way()` (the PHP twin of `around()` rounded by `path()` in `pg_graph_canvas.js`), `pg_look_examples_flow_marker()`. Ids carry the pane's prefix.
- A change to these parts of the editor changes the pattern in the same PR.

## What tests them?
- `test_look_examples_flow_editor_parts()` in `tests/look_examples_test.php`.

Related: docs/memory/ui/look-design-examples-patterns.md, docs/memory/ui/look-design-examples.md, docs/memory/workspace/workspace-flows-canvas-tools.md
