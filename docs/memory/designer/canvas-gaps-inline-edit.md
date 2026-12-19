---
name: canvas-gaps-inline-edit
description: The canvas's gap spaces between inline children are never an element's text - the inline editor's selection and the value it writes back skip them (_sdCanvasIsGap(), _sdInlineOwnRun(); #16799)
---

## Is a gap ever part of the element's text?
- No. `_sdCanvasIsGap(n)` (a `_sdGap` text node still holding its single space, `canvas-inline-spaces.md`) is skipped by every reader of the wrapper's text: the run the inline edit opens with selected (`_sdInlineOwnRun()`) and the value written back (`_sdInlineEditValue()`, which reads a clone without them). No gap reaches `props.text` or the saved tree.
- The Options panel shows `props.text`, never the canvas, so it needs nothing.

## What went wrong before?
- Symptom (#16799, after PR #16741 added the gaps): double-clicking a `p` with text "tail" and spans "A", "B" opened the edit with the gap between the spans selected; typing "Z" drew "AZBtail" and saved "Ztail".

## What if the operator types into a gap?
- A gap whose text is no longer one space is read as text, as text typed between two children was before gaps existed (they are drawn back where the page writes the element's text on the next redraw).

## Where is it tested?
- `tests/designer_canvas_inline_gaps_test.php` (`test_designer_canvas_gap_redraw_and_inline_edit`): the run and the value on a fake DOM, plain and markup reading, a gap typed into, no own text.

## What was met and left?
- At 390 px the selected element's padding handles (`.sd-cgb-h`) cover most of a one-line span's text, so a double-click in its middle lands on a handle; the same before this change.

Related: docs/memory/designer/canvas-inline-spaces.md, docs/memory/designer/designer-inline-text-editing.md
