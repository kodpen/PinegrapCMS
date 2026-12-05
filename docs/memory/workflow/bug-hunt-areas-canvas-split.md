---
name: bug-hunt-areas-canvas-split
description: Bug hunt of the Workspace canvas SVG break apart (canvas_split.php, PR #13638, 2026-12-05): the six faults it fixed, the issue it opened, what read clean
---

## What did the hunt read?
- `includes/workspace/canvas_split.php` (transforms, own boxes, placement, path and text boxes, definitions into svgDefs), the text lines and picture layer of `canvas_split_parts.php`, the picture file rows, and `tests/workspace_agent_canvas_split_test.php`, `tests/workspace_agent_canvas_parts_test.php`. The JavaScript it ports was only compared, never changed.

## What did it fix (PR #13638)?
- A path with numbers after a close (`Z 20 20`) looped forever in `ws_canvas_split_path_box()`: now it stops there, as the browser draws up to the error.
- Definitions joined to a document's svgDefs went through `preg_replace()` as the replacement: a `$5` or `\1` in them was eaten. A callback keeps them as written.
- A text's tspan line moved by `dy="1.2em"` was read as 1.2 px, so the text layer's lines lay on top of each other; an x of `10%` placed the layer at 10 px. Ems now count the text's size; a percent or other unit keeps an svg layer (`ws_canvas_split_length()`).
- The measured box of a text that stays svg ignored tspans' `dx`/`dy`: only its first line was in the box, and the picture clipped the rest.
- A picture layer read only the `opacity` attribute (a `style` opacity was lost), and a `display:none` picture showed.
- A `use` of a symbol with a viewBox was measured at the symbol's own size, not the use's width and height, so the icon's layer box and its painted picture were cut.

## What became an issue?
- #13642: the editor's Break apart (`svgBreakApart()` in pg_image_editor_svg.js) joins definitions with `String.replace`, which turns `$$` into `$` and reads `$&`.

## What read clean?
- Transforms, `M.svgPlace()`/`M.svgMatrix()`/`M.svgOwnBox()` ports, arcs (centre, sweep, extremes, glued flags), cubic and quadratic turning points, smooth reflections, the motion group, id renaming and the scope rename, the frame of an `add`, the file name and file row reach.
