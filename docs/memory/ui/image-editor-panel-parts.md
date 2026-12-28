---
name: image-editor-panel-parts
description: The Artifact Canvas side panel's own parts (tab line, mode bar, part, tile, icon row, number field, slider row, ruler, foot bar, row button, fold): makers, rules, keys, the panel's frame
module: image_editor
---

## Where are the parts?
- Makers in the core (`assets/js/pg_image_editor.js`) on `PgImageEditor.parts`: `part`, `tabLine`, `ratioTile`, `ratioTiles`, `iconRow`, `choice`, `numField`, `slideRow`, `ruler`, `footBar`, `arrowKeys`, colour control `swatches` (`image-editor-colour-control.md`); the mode bar is `modeSwitch()`.
- On `Editor.prototype`: `iconTile()`, `wordRow()`, `slide()` (`image-editor-panel-use.md`). Variants CP5 added: `image-editor-panel-turned.md`. Pure maths: the model's `PANEL`, tested in `tests/image_editor_panel_test.php`.
- Rules under "The panel's parts" in the stylesheet's Panel controls, from the drawing's `board.css` (`image-editor-panel-drawing.md`, board 7); tokens `--pgie-field`, `--pgie-field-h`, `--pgie-knob` in both themes' blocks. Built by CP1 #16233 to CP6 #16291.

## What is the panel's frame?
- A rail group's panel (Photo, Vector) starts with the mode bar: no title row. The sheet's close (small screens) stands at the bar's end (`.pgie-modehead`); a tool's Reset is a part head's action or in the foot bar.
- A tool of its own (Select, Text, Canvas, Animate…) keeps its title row, `.pgie-ph.pgie-headrow` (h2, action, close).
- In a parts panel the title row and mode head never shrink (#16383: a tall body squeezed them).
- With the Assistant offered, the tab line Layers | Assistant is above both (`pg_image_editor_assistant.js`).

## How does a panel use them?
- It adds `pgie-parts` to its body: the parts span the panel and draw their own hairlines; the panel (`.pgie-panel-parts`) runs the body to its foot, where `footBar()` stays. Which part a control becomes: `image-editor-panel-use.md`.

## How do the parts behave?
- Mode bar: the open mode shows icon and name and takes the width left; the others an icon, name in `title` and for a screen reader; more than five scroll sideways, never wrap.
- Tiles, icon rows, the mode bar and a tab line: the arrows move the focus along the row (`arrowKeys()`). A tile draws its option (`M.tileShape()` fits a ratio in 26 x 22 px; free is dashed); the caller's ratio has a dashed line inside (`.pgie-ratio-given`).
- Number field: `label.pgie-num`, letter and unit inside; typed with the panel's separator, a typographic minus or a plus (`M.numParse()`); Up and Down step one, Shift ten (`M.numStep()`); dragging the letter steps one a pixel (`M.numScrub()`). Width's and Height's letters: `M.sizeLetters()`, the words' first letters, two when equal (An, Al).
- Slider row: label in a 78 px column (phone 116), the `input[type=range]` unseen over the drawn track (keys, screen reader; one undo step a drag, ended on `change`), a small number field. Fill from 0 (`M.slideFill()`), a notch at 0 in a plus-and-minus range, a double click sets 0, focus draws the knob's halo.
- Ruler: `role=slider`, 4 px a degree (`M.RULER_PX`), slides the other way from the angle (`M.rulerOffset()`); a drag is `M.rulerAngle()` in half degrees; arrows, Home, End and the page keys; a double click sets 0; the angle can be typed beside it.
- Foot bar: Reset quiet on the left, Cancel soft and Apply primary on the right; a missing callback leaves its button out.
- Row button (`button.pgie-rowbtn`): label on the field ground across the panel, an icon at its end; `<b>` and `<small>` for a title and a note. Fold (`button.pgie-fold`): a part's muted name and a chevron. With `aria-expanded="true"` both turn the chevron.

## What did Crop become?
- Ratio tiles (the chosen ratio's name in the part head), Rotate and flip as an icon row, Straighten as the ruler, Crop shape as three tiles, Output size as two number fields, the foot bar with Reset. Adjust and Select: `image-editor-panel-adjust-select.md`.

Related: docs/memory/ui/image-editor-panel-use.md, docs/memory/ui/image-editor-panel-drawing.md, docs/memory/ui/image-editor-crop.md, docs/memory/ui/image-editor-rail.md
