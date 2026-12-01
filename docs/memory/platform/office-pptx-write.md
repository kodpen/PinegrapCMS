---
name: office-pptx-write
description: The .pptx writer of the Artifact Canvas's presentation save (CP3b): a slide per picture, the slide's size from the artboard, names, the parts written, how it is tested
module: office_pptx_write
---

## What writes a presentation?
- `includes/fn/office_pptx_write.php`, no library (ZipArchive, as `pg_xlsx_write_book()` and `office-new-files.md`): `pg_pptx_write_slides($path, $width, $height, $slides, $title)`, each slide `{name, jpeg}` (a JPEG file's path), one picture filling its slide.
- Parts: [Content_Types], `_rels`, `docProps/core.xml` (title) and `app.xml`, `ppt/presentation.xml`, `presProps.xml`, one slide master with one blank layout, an Office theme (Calibri), `ppt/slides/slideN.xml` named by `<p:cSld name>` and the picture's `<p:cNvPr name>`, `ppt/media/imageN.jpeg`.

## How big is a slide?
- `pg_pptx_write_size()`: a pixel is 9525 EMU (1920 x 1080 is 20 x 11.25 inches), scaled as a whole when a side would leave PowerPoint's 1 to 56 inches, so the slide keeps the artboard's shape.

## How is it tested?
- `tests/office_pptx_write_test.php`: the size rule, names escaped and every part well-formed, a three-slide file read back by `pg_pptx_design_read()` (count, size, order, one picture filling each slide), the names and pictures in the zip, `pg_office_read()` previewing it as a .pptx, refusals.

Related: docs/memory/platform/office-new-files.md, docs/memory/ui/image-editor-canvas-save.md
