---
name: workspace-flows-layout-down
description: A flow laid out top to bottom (FX1, #15605): the graph's layout key, the control beside Tidy, Tidy in rows, arrows from foot to head, the "+" and the add list
---

## Where is the layout kept?
- A key of the graph JSON: `layout: 'down'` for top to bottom; left to right is no key, so a graph written before it reads the same (`ws_flow_graph_normalize()`, `ws_flow_graph_present()`, `graphOf()` in workspace_flow.js). Anything else sent is dropped. A version keeps its own, as it keeps frames; no schema.
- The API's flow routes take it as `layout` (`right` or `down`) and name it on every graph they hand out: `workspace-flows-api-audit.md`.

## How is it chosen? (layoutChoice(), layoutSwitch())
- The bottom strip: a `pg-seg` of two icons beside Tidy, "Left to right" (`bi-arrow-right`) and "Top to bottom" (`bi-arrow-down`), the flow's own pressed, names as tooltips (`fl_layout_*`). Only while the draft may change (`addable()`).
- Under 480 px of canvas: a checked row "Top to bottom" in More.
- Switching asks once "Lay the boxes out again?" (`K.ask()` with `options.cancel`, "Lay them out again" / "Keep their places"): yes runs Tidy over the whole flow (`tidy(null, true)`), one undo step with the switch even when no box moves; no keeps the places and only the arrows' ends move. An undo brings the other layout back with its pressed button (`layoutMark()` from `drawCanvas()`).

## How does Tidy lay it out? (ws_flow_auto_layout())
- The same walk on swapped axes: a box stands in the row of its longest way in (`WS_FLOW_LAYOUT_ORIGIN + layer * WS_FLOW_LAYOUT_DOWN_STEP`, 176: a box, its data row and an arrow's pill), boxes of one row side by side `WS_FLOW_LAYOUT_STEP_X` (288) apart. A For each body's frame then grows downwards by itself (it is drawn round its boxes).
- The graph's own key decides, so Pinegrap AI drafts, patches and a flow from a table place new boxes under the box they follow too.

## How are the arrows drawn?
- The canvas core's `adapter.down()` (`pg_graph_canvas.js`): an arrow leaves the middle of a box's foot and ends on the middle of the next box's head (spread across it with slots); `curve(..., true)` runs vertically and comes in moving down. A named port keeps its own place. Flows passes `laidDown()`; the viewport carries `wsf-down`, which moves the in port to the head and the out port to the foot (backend.src.css).
- Outcomes leave from the one out port as before; their pills stand at the arrow's middle.

## What else follows it?
- The "+" after a free outcome: under the box's foot, past its data row (`plusSpot()`); the add list opens there.
- A box added after a box: one row under it, a column further right while one stands there (`placeAfter(..., down)`). On an arrow whose ends are closer than `INSERT_GAP_DOWN` (224): the end and the boxes after it move one row down (`LAYOUT_DOWN_STEP`, `insertOnEdge(..., down)`, `plan.axis`).
- Unchanged: the List view, the phone forms, the mini window of a scheduled action.

## Where is it tested?
- `tests/workspace_flow_draft_test.php` `test_ws_flow_tidy_down`; `tests/graph_canvas_test.php` (`down`); `tests/workspace_flows_canvas_test.php`: the strip's control and More row, `insertOnEdge` and `placeAfter` top to bottom.

Related: docs/memory/workspace/workspace-flows-tidy-map.md, docs/memory/workspace/workspace-flows-add-here.md, docs/memory/workspace/workspace-flows-canvas-tools.md, docs/memory/ui/graph-canvas-core-module.md
