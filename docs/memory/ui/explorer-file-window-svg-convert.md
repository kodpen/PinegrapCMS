---
name: explorer-file-window-svg-convert
description: The File Manager's file window converts an SVG to PNG, JPEG or WebP with Save (copy or replace, as Edit File did), and view_folders.php?file=N&window=1 opens the window on arrival
---

## How does the file window convert an SVG?
- For an `.svg` on the disk, under the Design File switch: "Convert this SVG to PNG, JPEG or WebP". On, it shows Format (PNG, JPEG, WebP) and "Create a copy instead of replacing the original" (on by default), the labels Edit File had. Off each time the window opens; turning it on makes the window unsaved.
- Save draws the SVG (its stored file, not unsaved text) onto a canvas at its natural size, at most 4096 px on the longest side, white behind a JPEG (`drawSvgForSave()`), and sends `svg_convert_data` and `svg_convert_create_copy` with `explorer_file_save`. A drawing that does not load is "SVG could not be rendered for conversion…" in the window's error line.
- The server (`pg_explorer_handle_file_save()`, `includes/explorer/handle_file_window.php`) takes only a PNG, JPEG or WebP data URL (`pg_explorer_svg_raster_decode()`; JPEG stored as `.jpg`), checked before anything is written. The picture's name is the saved SVG name with the new extension (`pg_explorer_svg_raster_name()`).
- Copy: a new file under a free name in the folder, with the description and design flag the window saves, written whole (`pg_file_write_whole()`) before its row; the SVG's own fields are saved as by any Save. The window then opens on the copy, as Edit File went to the copy.
- Replace: a name already used is refused first; the picture is written whole, the SVG removed only then, and the same row takes the picture's name, type and size; site settings naming the SVG follow (`pg_file_rename_follow_settings()`). The window opens again on the picture.
- The head's ⋯ rows "Save a copy as PNG/JPG/WEBP" (`rasterizeSvg()`, through `explorer_upload`) stay beside it.

## Why does Save send no text for an SVG?
- `.svg` is a text format (`pg_explorer_editable_formats()`) the window shows as a picture, with no text box. Save sends `content` only from a text window (`fileEdit.kind === 'text'`).
- Symptom fixed: saving an SVG's name, folder or description in the window sent the empty hidden box as its text and emptied the file on the disk (size 0).

## How does a link open the window?
- `view_folders.php?file=N&window=1` (the address the links to Edit File move to). With no `folder` and no `view`, the listing opens on the file's folder when the person may edit there (`check_edit_access()`); otherwise where it would anyway.
- Once the listing is in (the file is chosen, as `?file=N` alone does), `fetchFileEditor()` reads the file with `explorer_file_get`. A file the person may not edit (no folder edit right, a design file below Designer) is that answer's toast ("Access denied"); a missing one, "Sorry, the file could not be found.". The address is rewritten by the listing, so a refresh does not open it again.
- A click on a file uses the same `fetchFileEditor()`; a file the person may only look at still opens in a new tab on a click.

## How is it tested?
- `tests/file_window_svg_convert_test.php`: the decoder and the name (pure), the write order of copy and replace, the window's markup and Save, the arrival.

Related: docs/memory/plans/file-screens-removal-jobs.md, docs/memory/ui/explorer-file-window-head.md, docs/memory/platform/image-same-address-why.md
