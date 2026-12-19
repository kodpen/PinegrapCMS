---
name: canvas-inline-spaces
description: How the designer canvas draws the spaces the site shows between inline parts and at the edge of a span's text (sd-wrap-run, _sdCanvasRunGaps(), _sdCanvasDrawsGaps(); #16660)
---

## Why did the canvas lose the space beside an inline part?
- Symptom (#16660): the Accessibility Statement widget read "Erişilebilirlik Beyanı:Our Organization" and "Sayfa dilini belirtmiyor(3.1.1 Sayfanın Dili,A):3 sayfa" on the canvas; the visitor HTML of the same tree had the spaces.
- An inline semantic element sat in a `display:inline-block` wrapper (`.sd-wrap.sd-wrap-inline`), and a space at the edge of an inline-block's text collapses: "Beyanı: " lost its trailing space.
- The canvas builds elements with `createElement`, so nothing stood between two wrappers; the site writes a line break there, a space to the visitor.

## How is an inline element drawn now?
- A semantic element of an inline tag that is also `_sdIsPhrasing()` (only inline parts inside: the label and value spans, a `strong`, an `em`, a text link) gets `sd-wrap-run` beside `sd-wrap-inline`; `.sd-wrap.sd-wrap-inline.sd-wrap-run` is `display:inline`, like the span/text content wrapper. Its edge spaces stay.
- Other inline-tag elements (a `label`, a `button`, a link around blocks) keep the `inline-block` wrapper. A `.w-100` child still makes the wrapper a block (that rule's selector is more specific).

## Where does the canvas draw a space between children?
- `_sdCanvasRunGaps(kids)` returns, per child, whether a space text node goes before it: two phrasing neighbours that `_sdInlineJoins()` does not join (the page writer's own rule, `node-text-and-whitespace.md`), and both sides of a non-phrasing element of an inline tag (`_SD_INLINE_WRAP_TAGS`: label, button…), which the page writes on lines of its own. A block child or a child that writes nothing ends or skips the run as `_sdEmitKidsRuns()` does.
- Applied only where `_sdCanvasDrawsGaps(node)`: container, semantic, row and column children (`_SD_RUN_GAP_TYPES`), the kinds the writer runs through `_sdEmitKidsRuns()`; not a sentence (`_sdIsSentence()`, it lays out its own text) and not `pre`, `textarea`, `code` (written on one line with nothing between their parts).
- The space is a text node marked `_sdGap` (`_sdCanvasGapText()`).

## Is there a space before a semantic element's own text?
- No gap is drawn there. The canvas and `generateHTML()` put the text after the children, but the page writer (`_render_tree_node()`) writes it before them for every tag but a link or button with its label last: `<p>tail <span>A</span> <span>B</span></p>` reads "tail A B" on the site, "A Btail" on the canvas. Bug #16814; a gap belongs with that order fix.

## Is a gap ever part of the element's text?
- No: the inline editor and the value it writes back skip it (`canvas-gaps-inline-edit.md`, #16799).

## What keeps the spaces right after an edit?
- The gap sync of a one-node redraw (`canvas-gaps-redraw.md`, #16798).

## Where is it tested?
- `tests/designer_canvas_inline_gaps_test.php` runs `_sdCanvasRunGaps()` in Node on the issue's rows, the span paragraph, strong/em/a/label and a block in the run, and checks the CSS rule and the class. A second test draws trees on a small fake DOM: the redraw and the inline edit.

Related: docs/memory/designer/canvas-gaps-redraw.md, docs/memory/designer/canvas-gaps-inline-edit.md, docs/memory/designer/node-text-and-whitespace.md, docs/memory/designer/designer-incremental-canvas.md, docs/memory/designer/designer-inline-text-editing.md
