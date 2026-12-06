---
name: bug-hunt-areas-figma-converter
description: The bug hunt of the Figma converter (includes/fn/figma_import.php, 2026-12-06): what was read, the seven faults fixed in PR #13987, what was left and why
module: figma_import
---

## Which area was hunted?
- The converter alone: a frame of a Figma nodes answer to a designer tree (`designer/figma-import-converter.md`). The start's steps, token and picture fetch were hunt 57's (`bug-hunt-areas-figma-canva-starts.md`); the SVG allowlist `bug-hunt-areas-svg-sanitize.md`.

## What did PR #13987 fix?
- A straight line (Figma LINE, a divider) became a picture `height:0` and vanished: `pg_figma_drawn_box()` takes the drawn bounds, else the stroke weight.
- A fixed-width text in an auto layout row shrank: the text node passed no parent to `pg_figma_fixed_size()`, so no `flex-shrink:0`.
- A stroke on one side (a line under a row) was drawn on all four: `pg_figma_border_css()` reads `individualStrokeWeights`.
- Grid children were placed in layer order, not in their cells: the anchor indexes are written as `grid-column` / `grid-row` starts.
- An avatar (ellipse or rectangle filled by an image) lost its border, shadow and opacity: `pg_figma_edge_style()` and the opacity go on the image tag.
- A drop shadow on text was dropped and a blur on text not reported: `pg_figma_text_effects()`.
- A linear gradient was drawn as if the box were square and its handles at the edges: a diagonal on a wide box had the wrong angle, and handles inside the box stretched the stops. `pg_figma_linear_gradient($paint, $box)` maps both.
- Tests: `tests/figma_import_test.php`.

## What read clean?
- Escaping of characters and run styles, UTF-16 override positions, link schemes (http(s), mailto, tel), the cleaned font family, grid track text, the node and depth limits, hidden layers, icon detection, colour and text-style lists, bound variables.

## What was left and why?
- Mask layers (`isMask`) are drawn as boxes and their siblings are not clipped; the right look (clip, report, leave out) is a product choice and needs a report word in `figma_start.php`.
- Constraints (RIGHT, CENTER, SCALE) of children in a frame without auto layout are not read: every child is pinned left/top. A fidelity choice, not a fault.
- An OUTSIDE or CENTER stroke is drawn inside the box (`box-sizing:border-box`); dashed strokes are solid. Small, left.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/figma-import-converter.md
