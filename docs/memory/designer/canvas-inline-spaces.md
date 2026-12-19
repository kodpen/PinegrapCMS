---
name: canvas-inline-spaces
description: How the designer canvas draws the space at an inline part's edge and between inline neighbours (sd-wrap-run, _sdCanvasRunGaps()), as the page does (#16660).
---
## How does the canvas draw the spaces of inline parts?
- The canvas builds each child as its own element, with no line break between them, and an inline-block wrapper drops the spaces at its content's edges. Before #16660 it read "Erişilebilirlik Beyanı:Our Organization" and "a word before a bracket(kept)" where the page has the spaces.
- A wrapper of an inline element holding only inline parts (`_sdIsPhrasing()`) gets `sd-wrap-run` and is drawn `display:inline`, so a "Label: " or " (" edge space stays. An element with a `d-block`, `d-flex`, `d-grid`, `d-table` or `w-100` class keeps the inline-block wrapper. Selection, hover and drag work as on the span/text content wrappers, which were inline already.
- Between two inline neighbours the canvas puts a space text node where the page keeps the line break: `_sdCanvasRunGaps()` in `buildNodeEl()`, the same `_sdInlineJoins()` rule as `_sdEmitKidsRuns()`.
- A text edit inside a run of inline neighbours redraws the whole canvas, not the node alone (`_sdCanvasScopeOk()`): the space it decides lives in the parent.
- Test: `test_designer_inline_text_runs_canvas_gaps` in `tests/designer_inline_text_runs_test.php`.
