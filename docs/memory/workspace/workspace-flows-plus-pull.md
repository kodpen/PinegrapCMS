---
name: workspace-flows-plus-pull
description: The dashed "+" after a flow box pulled draws an arrow from the outcome it stands for, as the out port does (#14736); a press that does not move opens the add list
---

## What does pulling a box's "+" do?
- A press on a box's dashed "+" (`.wsf-out-plus`) is the flow's own (`pointerPress()`, kind `plus`, `data-plus-node` and `data-plus-on` on the button). Moved past the core's 4 px it becomes the core's `connect` from that box, its port the outcome the "+" stands for (`freeOutcome()`).
- Let go on a box: `arrowDrawn()` joins it on that outcome (`connect(from, to, on)`, `canConnect()` checks that outcome); on the empty canvas: `arrowDropped()`, the add list at that point. A press that does not move opens the add list (`pointerRelease()` clicks the "+": the captured pointer sends its click to the canvas).

## Why, and what stays?
- Before #14736 a pull from the "+" drew no arrow (only the dot did). Owner (2026-12-09): users take the "+" for the arrow's handle, so both draw.
- The arrow's "+" (`.wsf-edge-plus`) keeps its click only; keys, the List view and a read-only canvas (no "+" drawn, `addable()`) are unchanged.

## Where is it tested?
- Harness scenario "the "+" after a box pulled draws an arrow" in `tests/js/flows_canvas_scenarios.js`: on a box, on the empty canvas, a press that does not move, by touch (`h.touchDrag()`).
- 2026-12-09 full harness: 39 of 45; the six failing scenarios (first flow draws, zoom buttons, Wait box settings, server problems, no flow yet, New flow) fail the same on `development`.

Related: docs/memory/workspace/workspace-flows-add-here.md, docs/memory/ui/graph-canvas-core-module.md
