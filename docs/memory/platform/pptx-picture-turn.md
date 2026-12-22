---
name: pptx-picture-turn
description: A phone photo (a JPEG with an EXIF orientation) in a .pptx opened in the Artifact Canvas or previewed as slides loses its tag, not its pixels: the file's drawing turns it
module: image_editor_design
---

## Why is the orientation taken out?
- An Office file says how a photo is turned in its drawing (`a:xfrm` `rot`, `flipH`) and means the stored pixels, whatever the EXIF orientation says. The layer turns by `rot`; a browser turned the same photo by its tag too, so an upright phone photo lay on its side, squeezed into the wrong box (#17622).
- Only an uncropped, unflipped JPEG had it: a cut or flipped one is drawn again with GD, which drops the tag.

## How is it taken out?
- `pg_image_editor_design_as_stored()`, called by `pg_image_editor_design_picture_bytes()`, so the canvas (`design_file`, the API's canvas from a file) and the Slides tab share it: an Exif segment whose orientation is not 1 is cut out of the bytes. The rest stays byte for byte: no second compression, the colour profile kept.
- An Exif block whose orientation cannot be read goes too; one saying 1, or none, is handed on untouched. The segments are found by `pg_image_editor_design_jpeg_exif()`.
- Its other camera details go with it, as they do for a photo drawn again.

## What about a cut or flipped photo?
- Drawn again in the stored way up. `pg_image_editor_design_redraw()` writes the photo's colour profile back (`pg_image_gd_icc_plan()`): without it a phone's Display P3 photo comes out paler. An sRGB, grey or CMYK profile is not carried.

## And the upload cap?
- `pg_image_editor_keep_picture()` gets the photo without its tag, so the image engine shrinks it and turns nothing: 4032 × 3024 of orientation 6 is kept as 2560 × 1920.

## Where is the tag kept?
- A photo from outside a drawing is shown by its tag, so its shown size is given: `ws_canvas_photo_checked()` (Openverse) and `pg_canva_store_page()` (the Canva start) swap the sides for a quarter turn. Both gave the stored sides, so the layer or the sketch frame had the wrong ratio.

## What was checked?
- `tests/image_editor_design_test.php`, `tests/workspace_canvas_photos_test.php`. A written .pptx (orientations 1, 3, 5, 6, 8; plain, cropped, flipped) opened in the canvas and in Quick Look on a sandbox, beside LibreOffice's drawing: the same. Not a file saved by PowerPoint.

Related: docs/memory/platform/office-docx-picture-turn.md, docs/memory/ui/image-editor-design-file.md
