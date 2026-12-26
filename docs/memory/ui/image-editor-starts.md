---
name: image-editor-starts
description: The Artifact Canvas's "Start from a design" (AC7): the New image dialog's row, purpose chips, tiles, the designs files, the "Your picture" box filled from Files
module: image_editor
---

## What does a person see?
- The New image dialog's first row is the button "Start from a design" (not on a caller's mini bar). Opened, it shows the purpose chips All, Post, Story, Banner, Announcement, Sale, Event, Quote, Invitation (one row that scrolls) and tiles, three a row, two under 600 px: "Blank" first, then each design drawn small by the canvas's own layer drawing, its name and size under it.
- Cancel and Create stay at the dialog's foot while the rest scrolls.
- Picking a design hides the sizes, the custom size and the backgrounds; Create opens the design as the new canvas. Blank, or closing the row, brings back the blank board; so does a purpose chip that hides the picked design (`M.startPickAfter()`, since the 2026-11-29 hunt: before, Create opened a design no tile showed). A chip with no design yet says "No design for this purpose yet."; an unreadable index says "The designs could not be loaded.".
- A design's texts are ordinary text layers in the panel's language (`lang()` words, `pg_image_editor_strings_starts()`); a translation wider than its room is made smaller (`M.startTextFit()`, never under 8 px), then placed at its anchor (`M.startTextPlace()`: x by the align, y the top).
- Create puts the design's ground gradient and texture on the board (`closeNewImage()`; the texture since ML18, #17151).
- A design's device and layout open as empty photo frames, filled as any frame (ML19).
- A design opened counts as a change (the opening document is its empty board), so a save over an address keeps it.

## What is the "Your picture" box?
- An svg layer `{ type: 'svg', kind: 'g', slot: true, name: 'Your picture' }` whose markup is a light dashed rectangle (its corner radius from the design) with the words in its middle (`M.startSlotLayer()`). No new layer type; left unfilled it saves as drawn.
- Select's panel for one box: "Choose a picture" (where Files can be reached) opens the Image panel with its note and Picture from Files open (`image-editor-image-panel.md`, #16383). A picture from Files, or one from this computer, then fills the box instead of adding a layer.
- Filling: the picture cut to cover the box, centred (`M.startCover()`, the longer side at most 2000 px), kept as a new data picture, a JPEG only when it came as one, else a PNG (`M.startPictureType()`; before the 2026-11-29 hunt a GIF or WebP became a JPEG and its see-through parts turned black).
- A save makes the filled picture a files row, as a pasted picture. It is a picture layer with the box's id, place, size, turn, opacity, groups, their look and motion (`gfx`), its own motion and hidden state (`slotPut()`, the last three since that hunt), one undo step. Leaving Image and Sticker ends the picking.

## Where is the code?
- `assets/js/pg_image_editor_starts.js` (part `starts`, bundled after `elements`): `startDocument()`, `startThumb()`, the row, `slotPick()`, `slotPut()`, `slotFill()`; it wraps `addFilePicture`, `addPicture`, `svgPanel` and the Image panel.
- Core hook (artboard part): `Editor.newImageHeads`, rows above the sizes, each `fn(api)` with `api.close()` and `api.choose(make)`; `make()` gives `{ artboard, layers }` and `closeNewImage()` opens it. Rows under the sizes stay `Editor.newImageRows` (`image-editor-design-chooser.md`).
- The designs' files, checks and the set shipped: `image-editor-starts-designs.md`.
- Model section `STARTS`; rules under "Start from a design" in `pg_image_editor.src.css`.
- Tests: `tests/image_editor_starts_test.php` (model, the shipped designs against labels, fonts and sizes, a box filled on an editor). Every shipped design is opened on an editor, its document kept by `pg_image_editor_canvas_doc_json()` as a canvas save in Files keeps it and opened again by `M.canvasOpenDoc()`. The dialog and a fill from Files were not run in a browser.

Related: docs/memory/ui/image-editor-starts-designs.md
