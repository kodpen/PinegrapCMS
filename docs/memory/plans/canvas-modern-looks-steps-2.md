---
name: canvas-modern-looks-steps-2
description: Steps ML8-ML12 of plans/canvas-modern-looks.md, text: curved text, gradient and picture fill, hollow, echo and splice, highlight behind words, text that appears by word or letter
---

## Which steps are there? (claim as `[plan:canvas-modern-looks] ML8 — …`)
Lane 2 of the plan: ML8 and ML9 need nothing of ML5 to ML7 and go beside them; ML10 after ML6 and ML9. All in the text tool's files (`pg_image_editor_text.js`, the model's text section, `tests/image_editor_text_test.php`) unless a line names another; the one line layout (`textLayout()`) stays the source of every letter's place (`ui/image-editor-text.md`).

- ML8 (M): curved text. `arc`: the degrees the baseline bends through, -360 to 360; absent or 0 is straight, 360 a full circle, a minus bends downward.
  - Pure `textCurve(layout, arc)`: each letter's x, y and angle on the circle whose arc is the line's width; several lines lie on circles one inside the other. The box is the curve's bounds.
  - Stage: a `<text>` per letter with its own transform; canvas: the same numbers. No `textPath` (the sanitizer does not keep it).
  - Typing opens the straight text and bends it again at the end. A background (`bg`) is not drawn on a curved text; outline and shadow are.
- ML9 (M): text fill. In place of `color`: `grad` (ML1's value and Fill part) or `pic` (a file id: the picture cut to the letters, covering the box; `ready()` waits for it). `hollow: true` draws the outline alone (an outline of 0 becomes 0.04 em).
  - Stage: a gradient or pattern as the fill; canvas: the text's own canvas with `source-in`.
- ML10 (M): echo and splice. `echo`: `count` (1-5), `dx`, `dy` in em, each copy fainter by an equal step, under the text. `splice`: the outline stays and the fill moves by `dx`, `dy` in em.
  - The Text panel's Effects part joins them with the shadow kinds as tiles; one effect at a time, its numbers under Details.
- ML11 (M): highlight. `marks`: ranges of the text's characters (`from`, `to`, `kind`: `marker`, `brush`, `underline`; `color`).
  - Pure: `marksRects(layout, marks)` (a rectangle per line of a range), `marksAfterEdit(before, after, marks)` (ranges follow an edit by its common start and end; an emptied range goes), `brushPath(rect, seed)` (a rough stroke from a seeded generator).
  - While typing, the Highlight button marks the selection, or the word at the caret; pressed again on a marked range it clears it. Drawn under the letters by both renderers. Not on a curved text.
- ML12 (M): text that appears by word or letter (`pg_image_editor_motion.js`, `_render.js`). A text's motion gains `unit` (`whole`, `word`, `letter`) and `gap` (seconds between units).
  - Pure `M.motionUnits(layout, unit)` (each unit's letters and box) and the unit's own time inside `M.motionAt()`. `paintMoving()` and the stage's preview draw each unit as a cut of the text with its transform, as the typed-letters cut does today (`ui/image-editor-motion.md`).
  - Four ready presets for a text in the Motion popover: Rise, Fade, Pop, Slide, each by word or by letter.
  - A saved SVG keeps whole-layer motion only (`ui/image-editor-svg-motion.md`): a unit motion is left at rest there and the save's report line says so. The server's frames leave such a document to a browser.

Related: docs/memory/plans/canvas-modern-looks.md, docs/memory/ui/image-editor-text.md, docs/memory/ui/image-editor-motion.md
