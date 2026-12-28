---
name: image-editor-colour-control
description: The Artifact Canvas's colour control in every panel (X.swatches, CP3): site and palette dots in two rows, the colour input dot, none, the code typed in the head
module: image_editor
---

## What does it look like?
- A part (`image-editor-panel-parts.md`): its label in the head and, on the right, the colour's code without the hash (`.pgie-num.pgie-hex`). Under it the site's dots (`image-editor-site-colors.md`), "Site colours" in small after them, then the palette's eight dots (`.pgie-colors-row`), both rows at the same spacing.
- The chosen dot is ringed (`.pgie-dot.on`); the last dot is the colour input (`.pgie-dot.pgie-any`), ringed when the colour is in neither row. `opts.transparent` puts none first as a checker dot. Drawing line 15 (`image-editor-panel-drawing.md`).

## How does it behave?
- A dot picks at once (`pick(color, false)`); the colour input picks live while it moves, one undo step, and once more on its change, which makes no step of its own. The arrows move along the dots.
- The code is typed with or without the hash, six or three digits (`M.hexParse()`, in the model's `PANEL` section); anything else puts the shown code back. The field shows `M.hexText()`: empty for none or a colour that is not a hex code. The field is named by the control's label for a screen reader: no label of its own.
- The eyedropper is the last button of the palette row (`image-editor-eyedropper.md`). `opts.custom: false` leaves the colour input and it out. The callers and their `pick` did not change.

## Where does it sit?
- `X.swatches(label, value, pick, opts)` in the core (`pg_image_editor.js`), rows hung on by `X.swatchRows`. In a body built of parts it is one of them; in a body not yet built of parts it sits like a section (`.pgie-pb:not(.pgie-parts) > .pgie-part`).
- Rules under "The text panel's parts" in the stylesheet's Panel controls, copied from the drawing's `board.css`; on a phone the dots are 28 px. `.pgie-swatch` stays for the clip panel until its step (CP5) turns it.
- Tests: `tests/image_editor_panel_test.php` (`hexParse`, `hexText`).

Related: docs/memory/ui/image-editor-panel-parts.md, docs/memory/ui/image-editor-site-colors.md, docs/memory/ui/image-editor-text.md
