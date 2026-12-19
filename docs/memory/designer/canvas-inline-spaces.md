---
name: canvas-inline-spaces
description: How the designer canvas draws the spaces the site shows between inline parts and at the edge of a span's text (sd-wrap-run, _sdCanvasRunGaps(), the gap sync on a one-node redraw; #16660, PR #16741)
---

## Why did the canvas lose the space beside an inline part?
- Symptom (#16660): the Accessibility Statement widget read "Erişilebilirlik Beyanı:Our Organization" and "Sayfa dilini belirtmiyor(3.1.1 Sayfanın Dili,A):3 sayfa" on the canvas; the visitor HTML of the same tree had the spaces.
- An inline semantic element sat in a `display:inline-block` wrapper (`.sd-wrap.sd-wrap-inline`), and a space at the edge of an inline-block's text collapses: "Beyanı: " lost its trailing space.
- The canvas builds elements with `createElement`, so nothing stood between two wrappers; the site writes a line break there, which the visitor sees as a space ("a word before a bracket" "(kept)").

## How is an inline element drawn now?
- A semantic element of an inline tag that is also `_sdIsPhrasing()` (only inline parts inside: the label and value spans, a `strong`, an `em`, a text link) gets `sd-wrap-run` beside `sd-wrap-inline`; `.sd-wrap.sd-wrap-inline.sd-wrap-run` is `display:inline`, like the span/text content wrapper. Its edge spaces stay.
- Other inline-tag elements (a `label`, a `button`, a link around blocks) keep the `inline-block` wrapper. A `.w-100` child still makes the wrapper a block (that rule's selector is more specific).
- Selection (inset box-shadow), hover name tag, toolbar, drag handle and double-click editing were opened on a sandbox with the inline wrapper at 1440 and 390 px: all work.

## Where does the canvas draw a space between children?
- `_sdCanvasRunGaps(kids)` returns, per child, whether a space text node goes before it: two phrasing neighbours that `_sdInlineJoins()` does not join (the page writer's own rule, `node-text-and-whitespace.md`), and both sides of a non-phrasing element of an inline tag (`_SD_INLINE_WRAP_TAGS`: label, button…), which the page writes on lines of its own. A block child or a child that writes nothing ends or skips the run as `_sdEmitKidsRuns()` does.
- Applied only in container, semantic, row and column children (`_SD_RUN_GAP_TYPES`), the kinds the writer runs through `_sdEmitKidsRuns()`; a sentence (`_sdIsSentence()`) lays out its own text.
- The space is a text node marked `_sdGap` (`_sdCanvasGapText()`).

## What keeps the spaces right after an edit?
- A one-node redraw (`_sdCanvasRedrawNode()`, both the Options text field and the in-place edit commit) calls `_sdCanvasGapSync(el, node)` after the swap: the spaces before the new wrapper and before the next child's wrapper are set again from the parent's children. Editing "Label: " to "Label:" draws the space the site then writes.
- `_sdCanvasGapSync()` stands outside the "Incremental canvas" section; `tests/designer_incremental_canvas_test.php` stubs it.

## Where is it tested?
- `tests/designer_canvas_inline_gaps_test.php` runs `_sdCanvasRunGaps()` in Node on the issue's rows, the span paragraph, strong/em/a/label and a block in the run, and checks the CSS rule and the class.

## What was met and left?
- At 390 px the selected element's padding handles (`.sd-cgb-h`) cover most of a one-line span's text, so a double-click in its middle lands on a handle; the same before this change.

Related: docs/memory/designer/node-text-and-whitespace.md, docs/memory/designer/designer-incremental-canvas.md, docs/memory/designer/designer-inline-text-editing.md
