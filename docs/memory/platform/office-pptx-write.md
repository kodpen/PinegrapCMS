---
name: office-pptx-write
description: The .pptx writer of the Artifact Canvas's presentation save (CP3b, CP3c): a slide per scene, one picture or a plain scene's own text boxes, pictures and shapes; size, names, parts, tests
module: office_pptx_write
---

## What writes a presentation?
- `includes/fn/office_pptx_write.php`, no library (ZipArchive, as `pg_xlsx_write_book()` and `office-new-files.md`): `pg_pptx_write_slides($path, $width, $height, $slides, $title)`, each slide `{name, jpeg, boxes}`: its boxes when it has them (CP3c, below), else one JPEG picture filling it.
- Parts: [Content_Types], `_rels`, `docProps/core.xml` (title) and `app.xml`, `ppt/presentation.xml`, `presProps.xml`, one slide master with one blank layout, an Office theme (Calibri), `ppt/slides/slideN.xml` named by `<p:cSld name>`, `ppt/media/imageN.jpeg` for a picture slide, `ppt/media/slideN-K.png|jpeg` for a plain slide's pictures.

## How is a plain scene written? (CP3c)
- The editor's `M.slideBoxes(view)` decides: every visible layer a text, image, rect or ellipse, unturned, no field outside its type's list set (shadow, outline, text background, dash, ink, eraser, warp, `anim`, group keys…), board a `#rrggbb` or clear (white), no filter, adjust or frame. Otherwise the scene stays one picture, whole: never half of it as boxes.
- It sends `boxes {background, items}` beside the slide's JPEG; pictures as their own pixels (a JPEG source as JPEG, else PNG, at most 4096 px a side). The server checks them with `pg_pptx_write_boxes_clean()` (any fault refuses the whole scene: the JPEG is written) and `pg_image_editor_take_boxes()` decodes the pictures.
- `pg_pptx_write_boxes_xml()`: a text is a text box with no insets, `wrap="none"`, no autofit, one paragraph a line, the run's `latin`/`ea`/`cs` typeface the family name only (system stacks: Arial, Georgia, Comic Sans MS, Impact, Consolas; nothing embedded), size px × 0.75 pt, bold when weight ≥ 600, italic, colour with the layer's opacity as alpha, `spcPct` = line height / 1.2, `spc` = letter spacing × size.
- A picture is a `p:pic` stretched to its box, opacity as `alphaModFix`. A rect (roundRect with the radius as `adj`) or ellipse has a solid fill (a soft fill at 0.28) and a round-joined outline in its colour. The slide's background is a `p:bg` colour.

## Who else writes with it?
- An agent's canvas save with format `pptx` (`ws_canvas_save_pptx()`, `workspace/agent-canvas-save.md`): a picture slide per scene, no boxes.

## How big is a slide?
- `pg_pptx_write_size()`: a pixel is 9525 EMU (1920 x 1080 is 20 x 11.25 inches), scaled as a whole when a side would leave PowerPoint's 1 to 56 inches, so the slide keeps the artboard's shape.
- A board longer than 56:1 (the canvas takes 16 to 8000 px a side) cannot keep its shape: each side is then held inside 1 to 56 inches on its own, and `pg_pptx_write_size_kept()` false makes every scene its picture, stretched, so no box sits away from where it was drawn. 

- Every value PowerPoint's schema bounds is held to it (slide sides, `spc`, `a:ln w`, `sz`, `adj`): `pptx-write-hunt.md`.

## How is it tested?
- `tests/office_pptx_write_test.php`: the size rule, names escaped and every part well-formed, a three-slide file read back by `pg_pptx_design_read()` (count, size, order, one picture filling each slide), the names and pictures in the zip, `pg_office_read()` previewing it as a .pptx, refusals; the boxes' check, and a plain slide read back by `pg_pptx_design_read()` and `pg_pptx_canvas_slide()` to the same layers (the round trip), the slide beside it still one picture.
- `tests/image_editor_pptx_save_test.php`: `M.slideBoxes()` under Node (what stays a picture), boxes taken with their pictures.

Related: docs/memory/platform/pptx-write-hunt.md, docs/memory/platform/office-new-files.md, docs/memory/ui/image-editor-canvas-save.md, docs/memory/platform/office-pptx-design-reader.md
