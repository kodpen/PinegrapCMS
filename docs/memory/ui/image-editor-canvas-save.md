---
name: image-editor-canvas-save
description: How a photo's grown or trimmed canvas and an outward frame are saved (extend step), pictures from the computer as files rows, a canvas file keeping and reopening its document
module: image_editor
---

## How is it saved?
- `M.saveLayout()`: the canvas in output pixels (`w`, `h`), the picture's place on it (`x`, `y`), its size there (`pw`, `ph`) when it was resized on the canvas (`image-editor-picture-layer.md`) and the fill (the canvas's, else the outward frame's colour), sent as `extend` by a save hook for every mode but new. The overlay and frame are drawn at `M.saveSize()` over `M.saveBox()`.
- Server: `pg_image_edit_extend()` checks it (whole numbers, 1-8000, the picture touching the canvas, `#rrggbb` or transparent); the engine's `extend` step comes after redaction and before the overlay (Imagick `extentImage()`, GD `pg_image_edit_gd_extend()`); a transparent fill is white for a format without alpha. A crop shape cuts the picture before the canvas (its cut corners take the fill) and leaves the layers whole; before, it cut the whole canvas into an ellipse.
- The vignette covers the picture only, in the preview (`placeVignette()`) and the save.

## What happens to pictures from this computer?
- `addPicture()` keeps `fileName` and turns any type but PNG or JPEG into PNG. A photo over 2000 px is made smaller as a JPEG (`readPicture()`, #23087; it became a PNG, so eight phone photos sent 76 MB); a save refused with a bare 413 says `saveTooLarge`.
- A save sends each image or frame layer with a data: src and no `fileId`, in every scene (`M.animPictures()`), as `pictures` [{id, data, name}] for replace, new and a canvas's copy; a photo's copy sends none and keeps none (it keeps no document: the pictures are in its pixels).
- Before 2026-12-02 only the open scene's were sent: a closed scene's picture stayed a data: address, the document could not be kept (`pg_file_versions_doc_storable()`) and the saved .pptx or .png no longer opened with its layers ("This file cannot be opened in the Artifact Canvas.").
- After the file is written `pg_image_editor_pictures_saved()` keeps each as its own `files` row in the target folder, through the site's upload cap (`pg_image_upload_cap_apply()`, as a File Manager upload), points the document's layer at it (`src`, `fileId`) before the version keeps it, and answers `pictures` (layer id => {id, url}); `takePictures()` updates the editor. Nothing is sent before Save, so a cancelled edit leaves no file.

## How does a canvas keep its document in Files? (holder's review on #4741)
- `pg_image_editor_save_canvas()` writes an artboard's PNG, or a presentation's .pptx (`image-editor-presentation-save.md`), as new (`folder_id`), over the canvas (replace, a file of the same kind only) or beside it (copy), then `pg_image_editor_canvas_keep()` keeps the document as the newest version (source `new`, `saved` for a replace), after the pictures became files.
- A replace first keeps the pixels it writes over (`pg_file_versions_keep_current()`: a `save` row unless the newest version holds them; refused when that fails), as a picture's replace does. Before, a PNG photo drawn on as a canvas, or a canvas changed outside the editor, was overwritten with no version to restore.
- `pg_image_editor_open()` answers `canvas: true` with the document while the file still holds those pixels (`pg_image_editor_canvas_open_doc()`); the artboard part's `openFile()` opens it with `M.canvasOpenDoc()`, the canvas tools and no New image dialog. The Workspace's `ws_canvas_*` call the same `pg_image_editor_canvas_*` functions.

## Where is it tested?
- `tests/image_editor_artboard_test.php`: `pg_image_edit_extend()` and its box, `pg_image_editor_picture_list()`, GD's extend step (`pg_image_edit_gd_extend()`), a canvas document kept and opened again with its text layer, the save order.
