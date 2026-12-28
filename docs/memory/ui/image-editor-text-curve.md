---
name: image-editor-text-curve
description: Curved text on the Artifact Canvas: the arc field, textCurve() bending the one line layout, a <text> per letter on the stage, typing straight, no background, left to a browser by the server
module: image_editor
---

## What is a curved text?
- A text layer's `arc`: the degrees the baseline bends through, -360 to 360 (`M.textArc()` clamps; absent, 0 or no number is straight). 360 is a full circle; a plus bends upward round a centre below the text, a minus downward round one above it.
- The Text panel's Curve slider row sits under Size in the font part (-360 to 360, its notch at 0, the unit °). Label key `textCurve` in `pg_image_editor_strings_text()`. Added by ML8 (#16944).
- Every slider row's value column (`.pgie-slide`) is 58 px since #16944: at 52 px a signed angle (+140°) was cut, here and in an Animate key's Rotation row.

## How are the letters placed?
- `textLayout()` stays the one source: with an arc it measures each character's x and width (`chars [[c, x, w]]` on every line) and hands the layout to `textCurve(layout, arc)`, which answers it with `curve: { arc, cx, cy, letters: [{ c, x, y, a, w, n }] }` and the box (`w`, `h`) set to the bounds of the letters' turned cells.
- A letter of several signs (an emoji family, a flag, an accent) is one entry; right-to-left letters stand in reading order: `image-editor-text-letters.md`.
- The widest line is the arc of the circle (radius = width / angle). The next lines lie on circles one line height inside (upward) or outside (downward). A letter keeps its distance along its line's baseline; `n` counts it as typing and the motion count (a new line is one), so a `typed` cut keeps the finished curve's box and places.
- `textFit()` keeps a curved text's middle, whatever its alignment: a curve is even round it.

## How is it drawn?
- Stage `node()`: a `<text>` per letter with `translate(x y) rotate(a)`, x at minus half its width. No `textPath`: `pg_svg_sanitize()` does not keep it. Canvas `paint()`: the same numbers, letter by letter. Outline and shadow as on a straight text; a background (`bg`) is not drawn on a curved text.
- Typing opens the straight text (the typing box lays it out with `arc: 0`, centred on the curve's middle) and the text bends again when typing ends.
- The server's own drawing leaves a curved text to a browser (`arc` is not among its known text fields; 0 counts as empty). Tested in `tests/image_editor_text_test.php`.

## What does not follow the curve yet?
- Text to outlines (`outlineText()`) and a scene saved as PowerPoint's own boxes lay out the straight lines.

Related: docs/memory/ui/image-editor-text.md, docs/memory/ui/image-editor-modern-looks.md
