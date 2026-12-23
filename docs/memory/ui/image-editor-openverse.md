---
name: image-editor-openverse
description: Free photos in the Artifact Canvas's Photos mode: the browser asks the site, copied and linked photos, a picture layer with its credit, a photo dragged onto a frame
module: image_editor
---

## Where is it offered?
- In the Photos mode, the Photo rail item's first mode on every canvas and opened photo (`image-editor-rail.md`; owner 2026-12-18, `workflow/decisions-made-product-254.md`). Photos opens first on a canvas, Crop on an opened photo. Its panel: `image-editor-photos-mode.md`.
- Import's row Free photos opens that mode with the focus in its search field (`openOpenverse()`); offered where the rail has `photos`.

## What does the browser ask?
- Only the site, never a photo source: `free_photos` {q, page} and `free_photo` {id} on `image_editor_api.php` (60 a minute a person together). The site asks the Kodpen API (`platform/photo-route.md`).
- `free_photos` answers `photos` in the order they came, not cut to 20, and `more`. A site with its own Unsplash key gets none of source `unsplash` there. The address of the picture itself (`full`) goes only with a `link` photo.
- `M.openverseRecord()` checks each: an id, an https `thumb` (the tile's picture, from the source), `keep` `copy` or `link`; links only over https.

## What does a picked photo become?
- `Editor.prototype.freePhoto(id)` asks `free_photo`, for a pick and for an assistant's photo (`workspace/assistant-canvas-photos.md`).
- `copy`: the answer is the picture's bytes, read by `readPicture()` (at most 2000 px, PNG or JPEG, as `addPicture()`), so its src is a `data:` address and a save keeps it as the site's own `files` row.
- `link`: the answer is the fresh record; the layer keeps the address on `images.unsplash.com`, no file, with the credit of a photo From Unsplash (`image-editor-unsplash.md`).
- `M.openverseLayer()`: middle of the view, at most 60 % of it, `fileName` and `alt` the title, `credit` {source, title, creator, creatorUrl, license, licenseUrl, page}.
- Its panel (the picture type's `panel`, first; the frame type's too, for the frame Crop on a canvas makes of it, `image-editor-canvas-crop.md`) shows "Photo by {creator} via Openverse · {licence} · Original page", each linked where the record gave an https address (`M.openverseCredit()`); another source by its names. CC0 and PDM ask for no credit; it is kept as Openverse asks, and so a person can check the source.

## What does a free photo dragged onto a picture frame do?
- It fills the frame, one undo step, with `credit`, `alt` and the title as `fileName`, so the frame's panel shows the credit line (#17441). `placeOpenverse()` asks `frameUnderTile()` at the tile's press, before `takeTileDrop()`, and calls `frameFillFrom()` once the pixels are read. Before, it lay over the frame as a new layer.
- A frame deleted while the photo loads: the photo is a layer at the drop point.
- A click on a tile with a frame only selected adds a layer, as a site picture's tile does; the frame's Choose a picture ends when the Photos mode opens.
- `credited()` (`pg_image_editor_frames.js`) drops `credit` and `alt` when a frame gets another picture or Remove picture. Before, the old photo's credit stayed on the frame.

## What does the panel's content policy need?
- Nothing for the free photos: tiles load under img-src `https:`. `https://api.openverse.org` still stands in connect-src (`waf/waf-csp-builtin-and-reporter.md`) from when the browser asked it.

Tests: `tests/image_editor_openverse_test.php` (the site's answers, the records, the layers, the states), `tests/image_editor_rail_test.php` (the mode on each profile).
