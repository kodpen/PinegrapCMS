---
name: office-docx-picture-turn
description: A phone photo (a JPEG with an EXIF orientation) put into a .docx is turned in its drawing, not in its pixels, so Word and LibreOffice show it upright as the preview does
module: office_docx_picture
---

## Why is a picture's drawing turned?
- Browsers, so the file window's and a channel's preview, show a JPEG upright by its EXIF orientation; Word and LibreOffice draw the stored pixels. A channel's Upload sends the device's bytes as they are, so a phone photo was saved sideways until the Word picture hunt.

## How is the orientation read?
- From the JPEG's own bytes, as browsers read it: `pg_office_docx_picture_turn()` through the image engine's `pg_image_jpeg_exif_orientation()`; 1 when there is none or it cannot be read. `pg_office_docx_picture_request()` returns it as `turn` (1 for PNG and GIF).
- The pixels are not touched (the image engine is the only place that does).

## What is written?
- As Word writes a turned picture: `a:xfrm` `rot` in 60,000ths of a degree clockwise and `flipH`/`flipV`, the mirror applied before the turn (`pg_office_docx_picture_turn_xfrm()`): 2 flipH, 3 rot 180°, 4 flipV, 5 flipH + 270°, 6 90°, 7 flipH + 90°, 8 270°.
- `wp:extent` and `a:ext` are the stored size; `wp:effectExtent` makes up the shown size on the line (negative on the sides, positive top and bottom for a quarter turn of a wide picture).
- The size is worked out as shown (sides swapped for 5 to 8), then shrunk to the text's width and height (`office-docx-pictures.md`).

## What was checked?
- `tests/office_docx_picture_hunt_test.php`; photos of orientation 5, 6 and 7 opened in LibreOffice (PDF) beside the browser's upright picture: the same. Not opened in Word.

Related: docs/memory/platform/office-docx-pictures.md, docs/memory/platform/office-docx-picture-hunt.md
