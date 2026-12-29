---
name: image-editor-text-highlight
description: Text highlight on the Artifact Canvas (ML11): the marks field, marksRects() from the layout's character edges, marksAfterEdit() while typing, the seeded brushPath(), right-to-left lines
module: image_editor
---

## What do marks store?
- A text layer's `marks`: `[{ from, to, kind, color }]`, ranges of the text's characters (code points; a new line counts as one, as typing and the motion count). `kind` is `marker`, `brush` or `underline`; `color` `#rrggbb`. Absent or empty is no highlight.
- `M.textMarks(marks, n)` answers them as drawn: whole numbers inside the text, an unknown kind as marker, a missing colour the kind's own (`M.TEXT_MARK_COLORS`), an empty or reversed range dropped, at most `M.TEXT_MARK_MAX` (200).

## How are they placed?
- `textLayout()` stays the source: on a straight text with marks every line gets `stops` (each character's left edge, the last the line's width, each where its letter stands, `textLetterX()`) and `start` (its first character's place in the text). A text without marks measures nothing more; a typing cut (`textTyped()`) keeps the stops of the letters typed.
- `M.marksRects(layout, marks)`: a rectangle per line a range touches, `{ x, y, w, h, kind, color, seed }` in the box's frame. A marker covers the letters' middle and lower part (0.55 em above the baseline, 0.72 em tall), a brush the whole line 0.12 em past the letters, an underline a 0.09 em band 0.1 em under the baseline. A curved text (ML8) has none.
- Right-to-left letters: `textSpans()` turns each such stretch (`textRtlRuns()`, digits inside left to right), so a range can be several rectangles; before, an Arabic word's mark lay under another word. A line with letter spacing is turned the same way (`textTurned()`), its marks over the gaps between the letters too: `image-editor-text-letters.md`.
- `M.brushPath(rect, seed)`: a rough closed SVG path round the rectangle from the model's seeded generator (`seeded()`, mulberry32); the seed comes from the range's start and the line, so the stage and the save draw the same stroke.

## How are they drawn?
- Under the letters, over the background, under an echo's copies, by both renderers: stage `textNode()` (`markNode()`: a path for a brush, a rounded rect else), canvas `drawBody()` (`drawMarks()`, `Path2D` of the same path). The shadow falls from them as from the text.
- While a text is typed its marks and background are drawn on the stage under the typing box, whose own background turns clear.

## How do they follow typing?
- `typeText()` runs `M.marksAfterEdit(before, after, marks)`: the common start and end of the two texts stay; a range before the edit stays, one after it moves, an edge inside the changed part goes to the end of what was typed there; a letter typed at a range's end stays outside it; an emptied range goes. The common start and end decide an ambiguous edit.

## What does not follow it?
- The server's drawing leaves a text with `marks` to a browser (an unknown field; `tests/image_editor_text_test.php`). A .pptx scene and text to outlines show the plain text.
- Added by plan `image-editor-modern-looks.md`, step ML11.

Related: docs/memory/ui/image-editor-text-highlight-button.md, docs/memory/ui/image-editor-text.md, docs/memory/ui/image-editor-text-curve.md, docs/memory/ui/image-editor-text-echo-splice.md
