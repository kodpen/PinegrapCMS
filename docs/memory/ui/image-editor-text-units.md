---
name: image-editor-text-units
description: Canvas text appearing or leaving by word or letter (ML12): unit and gap, motionUnits(), unit time in motionAt(), the layout cut, the Motion popover row
module: image_editor
---

## What does a text's motion store?
- On a text's `anim.in` or `anim.out`: `unit` (`whole`, `word`, `letter`; absent is whole) and `gap`, seconds between two units' starts (0-2; absent: `M.MOTION_GAP`, 0.12 for a word, 0.04 for a letter).
- Played by units only for the kinds `M.MOTION_UNIT_KINDS`: Fade, Slide, Rise, Pop. Another kind, another layer type or `whole` moves the layer whole (`M.motionUnit()`).

## What are the units?
- `M.textUnitRanges(text, unit)`: `[from, to)` ranges of code points, a new line counted as one (as typing, the marks and the curve's `n` count): a word is a run between blanks, a letter one letter as read (`textLetters()`, `image-editor-text-letters.md`) that is not blank.
- `M.motionUnits(layout, unit)`: `[{ i, unit, from, to, box }]` from `textLayout()`. A straight line's box is the line's band between the unit's edges (its `stops`, measured for a text by units as for one with marks); a curved text's (ML8) the bounds of its letters' turned cells.

## How does the timing work?
- A phase by units lasts its `ms` plus `gap` times the units before the last (`motionSpans()`), so the loop starts when the last unit is in and the out starts so the last unit ends at the end.
- `M.motionAt(l, t, end)` leaves a phase by units out (the layer as a whole stays at rest there); `M.motionAt(l, t, end, unit)` answers that unit alone: unit i starts i gaps after the phase's start and runs `ms`. A slide or rise moves by the unit's box.
- `M.motionSplitAt(l, t, end)`: the unit the text is drawn by at t (before and while the in runs, from the out's start), else null and the text draws whole.

## How is it drawn?
- Each unit is the text with `cut: [from, to]`: `textLayout()` keeps every letter where the whole text has it (`textCut()`; a curved text keeps its letters in the range). The box stays the whole one, so a gradient or picture fill (ML9) still runs across the whole text; the background covers each unit's own letters.
- Canvas `paintMoving()` → `paintUnits()`; stage `motionGroup()` → `motionUnitsGroup()`, a group per unit built once per split and then only moved. Both turn and scale a unit about `M.motionUnitPivot()`, its box's middle turned with the text.

## Where is it chosen?
- The Motion popover of a text, under the In, Loop and Out rows: the row "Text appears" with Whole text, By word, By letter; with a unit, the "Delay between" slider row in seconds (`motionUnitRow()`).
- A unit goes on the text's entrance and exit; a text with neither gets the Rise entrance by that unit. Whole text drops `unit` and `gap`. So the ready presets are Rise, Fade, Pop and Slide each by word or by letter.
- "Whole" alone was already a key ("Tam sayı", a number); the row says "Whole text" / "Bütün yazı". Labels: `pg_image_editor_strings_motion_units()`, merged into `pg_image_editor_strings_motion()`.

## What does not follow it?
- A saved SVG moves whole layers only (`image-editor-svg-motion.md`): a unit motion is left at rest there, and the save's line adds "Words and letters that appear one by one stay still in an SVG file." (a still note, `pg_image_editor_svg.js`).
- The server's frames leave such a document to a browser: `pg_picture_motion_held()` answers `unit` (`tests/picture_motion_test.php`).
- Tests: `tests/image_editor_motion_test.php` (units, boxes, cuts, timing). Added by plan `image-editor-modern-looks.md`, step ML12.

Related: docs/memory/ui/image-editor-motion.md, docs/memory/ui/image-editor-text.md, docs/memory/ui/image-editor-svg-motion.md
