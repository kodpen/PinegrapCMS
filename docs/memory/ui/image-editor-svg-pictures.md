---
name: image-editor-svg-pictures
description: Import of an SVG with pictures written inside it, Artifact Canvas: each becomes a picture layer, the art cut around it; what stays, what is left out, what the person is told
module: image_editor, image_editor_svg_pictures, image_editor_words
---

## What happens to a picture inside an imported SVG?
- Import takes it out as a picture layer in its place, the drawing cut around it as around a text (`workspace/agent-canvas-words-apart.md`). A document with pixels written inside an SVG layer is never kept, so before this such a canvas was saved as a flat picture.
- Its bytes go the way of a picture dropped from this computer (`readPicture()`): held in the open editor, at most 2,000 px a side, WebP and GIF as PNG, and written as a file of the site by the save. A canvas closed without saving leaves no file.
- The whole import is one undo step. The drawing's texts stay in the art; "Take the words out" does them (`ui/image-editor-svg-words.md`).

## Who decides which picture comes out?
- `ws_canvas_words_svg()` alone, called with `$texts = false` by `pg_image_editor_svg_pictures()` (`includes/fn/image_editor_svg_pictures.php`, loaded by the import action); there is no twin in JavaScript. The browser lays the answer (`pg_image_editor_svg_pictures.js`).
- The import request sends `taken`, the document's ids; without it `svg_import` answers the cleaned drawing alone, as before.
- Imports run one after the other (`importSvgRequest()`), so two files dropped together never get the same ids.

## Which pictures stay in the drawing?
- One under a clip path or a mask, under a filter, slanted, stretched, mirrored or cut to its frame, and one a `<use>` or a pattern draws. They keep their pixels, the notice counts them and gives each reason once, and the canvas can then only be saved as a flat picture.
- Opacity and rotation do not hold a picture: they become the layer's own.
- One the drawing never shows (`display:none`, an unused definition) is dropped without a word.

## Which types come in?
- PNG, JPEG, WebP and GIF, read from the bytes and never from the type in the address (`pg_image_editor_svg_picture_read()`). Any other (BMP, SVG, AVIF, broken bytes) is left out and named in the notice.

## Is the same picture twice one file?
- Yes in a save into Files: `pg_image_editor_pictures_saved()` keeps equal bytes once and points every layer at it. A canvas sent to a Workspace channel (`ws_canvas_pictures_keep()`) still writes one a layer.

## What about an agent's SVG?
- It is still refused with a picture written inside; the error says to send the picture with `POST /files` and name its address in the `image` element.

## What was measured?
- A drawing of 597 KB with three pictures (436 KB as files): the document without the layers' pixels is 20 KB, 3 picture layers, 3 files, no pixel different on a 1200 x 675 board. A drawing without pictures imports as before.
- Tests: `tests/image_editor_svg_pictures_test.php`, `tests/photo_location_new_files_test.php`.

Related: docs/memory/ui/image-editor-import.md, docs/memory/ui/image-editor-svg-words.md, docs/memory/workspace/agent-canvas-words-apart.md, docs/memory/ui/image-editor-canvas-save-kept.md
