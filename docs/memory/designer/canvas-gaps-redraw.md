---
name: canvas-gaps-redraw
description: How a one-node canvas redraw sets the inline gap spaces again, up through inline ancestors such as an em or a strong (_sdCanvasGapSync(); #16798)
---

## What keeps the canvas spaces right after a one-node edit?
- A one-node redraw (`_sdCanvasRedrawNode()`, both the Options text field and the in-place edit commit) calls `_sdCanvasGapSync(el, node)` after the swap: the spaces before the new wrapper and before the next child's wrapper (or a link's label written last) are set again from the parent's children and own text (`_sdCanvasNodeGaps()`). Editing "Label: " to "Label:" draws the space the site then writes.
- While the parent is inline (`_sdIsPhrasing()`: an em, a strong, a text link), the node's text is also the parent's edge text, so the sync goes up and sets the spaces around the parent's wrapper in its own parent, through every inline ancestor. Symptom (#16798): "Order" + em(span ": with" edited to "with") read "Orderwith" on the canvas, "Order with" on the site, until a full redraw.
- `_sdCanvasGapSync()` stands outside the "Incremental canvas" section; `designer_incremental_canvas_test.php` stubs it.

## Where is it tested?
- `tests/designer_canvas_inline_gaps_test.php` (`test_designer_canvas_gap_redraw_and_inline_edit`): a span inside an em edited from ": with" to "with" and back, and a span two inline levels down (strong > em > span) before a span "tail"; the one-node redraw must read as a full redraw.

Related: docs/memory/designer/canvas-inline-spaces.md, docs/memory/designer/designer-incremental-canvas.md
