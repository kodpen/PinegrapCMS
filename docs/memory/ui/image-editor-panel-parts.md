---
name: image-editor-panel-parts
description: The Artifact Canvas side panel's own parts (tab line, mode bar, part, tile, icon row, number field, slider row, ruler, foot bar): makers, rules, keys, the panel's frame, how a panel uses them
module: image_editor
---

## Where are the parts?
- Makers in the core (`assets/js/pg_image_editor.js`) on `PgImageEditor.parts`: `part`, `tabLine`, `ratioTile`, `ratioTiles`, `iconRow`, `choice`, `numField`, `slideRow`, `ruler`, `footBar`, `arrowKeys`, colour control `swatches` (`image-editor-colour-control.md`); the mode bar is `modeSwitch()`. Variants CP5 added: `image-editor-panel-turned.md`. Pure maths in the model's `PANEL` section, tests `tests/image_editor_panel_test.php`.
- Rules under "The panel's parts" in the stylesheet's Panel controls, copied from the drawing's `board.css` (`ui/image-editor-panel-drawing.md`, board 7); tokens `--pgie-field`, `--pgie-field-h`, `--pgie-knob` in both themes' blocks. Plan: `plans/canvas-panel-redraw.md`; CP1 (#16233) built them with Crop.

## What is the panel's frame?
- A rail group's panel (Photo, Vector) starts with the mode bar: no title row. The sheet's close (small screens) stands at the bar's end (`.pgie-modehead`); the tool's header action (`Editor.headers`, Reset) is a part head at the right over the body (`.pgie-headact`) until its step places it in a foot bar or a part head.
- A tool of its own (Select, Text, Canvas, Animate…) keeps its title row, `.pgie-ph.pgie-headrow` (h2, action, close).
- With the Assistant offered, the tab line Layers | Assistant is above both (`pg_image_editor_assistant.js`).

## How does a panel use them?
- It adds `pgie-parts` to its body: the parts span the panel and draw their own hairlines; the panel (`.pgie-panel-parts`) runs the body to its foot, where `footBar()` stays. A body without it keeps the old padded column.
- No look of its own: a part the kit lacks is asked of the architect.

## How do the parts behave?
- Mode bar: the open mode shows icon and name and takes the width left; the others an icon, name in `title` and for a screen reader; more than five scroll sideways, never wrap.
- Tiles, icon rows, the mode bar and a tab line: the arrows move the focus along the row (`arrowKeys()`, kept from the editor's layer keys). A tile draws its option (`M.tileShape()` fits a ratio in 26 x 22 px; free is dashed); the caller's ratio has a dashed line inside (`.pgie-ratio-given`).
- Number field: `label.pgie-num`, its letter and unit inside; typed with the panel's separator, a typographic minus or a plus (`M.numParse()`); Up and Down step one, Shift ten (`M.numStep()`); dragging the letter steps one a pixel (`M.numScrub()`, `live` while dragging, `change` on letting go); a press on the letter without a drag selects the field. The letters of Width and Height are the first letters of their translated words (W/H, G/Y): no strings of their own.
- Slider row: label, the `input[type=range]` kept unseen over the drawn track (keys, screen reader, one undo step a drag: the caller ends the step on `change`), and a small number field. Fill from 0 (`M.slideFill()`), a notch at 0 in a plus-and-minus range, a double click sets 0, focus draws the knob's halo.
- Ruler: `role=slider`, 4 px a degree (`M.RULER_PX`), it slides the other way from the angle (`M.rulerOffset()`, -7.5 degrees is 30 px right); a drag is `M.rulerAngle()` in half degrees; arrows, Home, End and the page keys as the range input did; a double click sets 0; the angle can be typed beside it.
- Foot bar: Reset quiet on the left, Cancel soft and Apply primary on the right; a missing callback leaves its button out.

## What did Crop become?
- Ratio tiles (the chosen ratio's name in the part head), Rotate and flip as an icon row, Straighten as the ruler, Crop shape as three tiles, Output size as two number fields, the foot bar. Its title-row Reset (`Editor.headers.crop`) is gone: Reset is in the foot bar.
- Adjust and Select (CP2): `image-editor-panel-adjust-select.md`.

Related: docs/memory/ui/image-editor-panel-drawing.md, docs/memory/plans/canvas-panel-redraw-screens.md, docs/memory/ui/image-editor-crop.md, docs/memory/ui/image-editor-rail.md
