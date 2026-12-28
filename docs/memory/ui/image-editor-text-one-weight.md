---
name: image-editor-text-one-weight
description: Which weight a text layer of the Artifact Canvas is drawn in when its font has no bold face (Poster, a Google font with one weight): never a bold the browser makes up (#21768)
module: image_editor
---

## In which weight is a text drawn when its font has no bold?
- In the heaviest weight the font has. A browser thickens a face by itself when 600 or more is asked and the family's faces are all lighter; the letters of Impact then ran into one another (#21768, PR #21816).
- The layer keeps the weight that was chosen; only the drawing asks the font. Another font shows the bold again.

## Where is it decided?
- `textWeightDrawn(l)` in `pg_image_editor_model.js`. `textFont()` uses it, so the box is measured in the weight that is drawn; the stage, the typing box, the saved picture, video frames and chart words follow. A new place that writes a font weight by itself calls it too.
- Canvas 2D has no switch for a made-up bold, so the weight itself is lowered; CSS alone would leave the saved picture thick.

## How does it know what a font has?
- System stack: the first family this computer has (`hasFamily()`, a text's width against three generic families), looked up in `TEXT_ONE_WEIGHT` (Impact, Haettenschweiler, Arial Narrow Bold, Franklin Gothic Bold). With none of them the sans-serif at the end keeps its bold.
- Web font: the weights of its faces in `document.fonts` (`textFaceRange()`), read again after each load.

## What does the panel show?
- Bold is off and cannot be pressed, the weight list under Details shows the font's one weight, and a line under the buttons says why. Several texts selected: only when every one is in such a font.
- The font samples in the panel carry `font-synthesis-weight: none`.

## What is different in a saved SVG?
- It keeps the layer's own weight with `font-synthesis-weight: none`: it is opened on computers with other fonts, where the next family may have a bold. `pg_svg_sanitize_properties()` lets the property through.

## Slides, stickers, the server?
- A slide names one family, so a text box in Impact is never bold there.
- A sticker reads `TEXT_FONTS`; its label was regular already.
- The server refuses a font file of another weight than asked and leaves the text to a browser: no made-up bold.

## What about a canvas saved before?
- Opened again, its Poster title is thinner; the box is as wide. Saved picture files are not drawn again.

## What is not covered?
- A system font outside the list with one weight (Android's Droid Sans Mono), and words in a system font inside an svg layer: the browser may still thicken them.

## Tests?
- `tests/image_editor_one_weight_test.php`. A container has no Impact: rename the family of a one-weight font file (Anton) to Impact in `~/.fonts` to see it.
