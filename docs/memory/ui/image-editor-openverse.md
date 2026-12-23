---
name: image-editor-openverse
description: Free photos (Openverse) in the Artifact Canvas's Photos mode: keyless CC0 and public domain search, pixels via its proxy, a picture layer saved as a file with its credit
module: image_editor
---

## Where is it offered?
- In the Photos mode, the Photo rail item's first mode on every canvas and opened photo (`image-editor-rail.md`; owner 2026-12-18, `workflow/decisions-made-product-254.md`). Photos opens first on a canvas, Crop on an opened photo. Its panel: `image-editor-photos-mode.md`.
- Import's row Free photos (Openverse) opens that mode with the focus in its search field (`openOpenverse()`); offered where the rail has `photos`.

## What is asked, and under which licence?
- The browser asks `https://api.openverse.org/v1/images/` itself (CORS `*`), keyless: `license=cc0,pdm`, `category=photograph`, `page_size=20` (the keyless maximum) (`M.openverseListUrl()`; the examples' address is `M.openverseExamplesUrl()`, the same with `q=Nature&page=1`). A keyless caller gets 100 calls a minute and 1,000 a day per IP; a 429 shows "Openverse is busy. Try again later."
- Licence: only CC0 and the Public Domain Mark. `M.openverseRecord()` drops any other record, and one whose id is no UUID; it keeps creator, title, licence and original page, links only over https.
- Tile and pixel addresses are built from the id on Openverse's own thumbnail proxy (`/v1/images/{id}/thumb/`, `?full_size=true` for the photo), never taken from the record, so only that host is fetched.

## What does a picked photo become?
- Unlike Unsplash (`image-editor-unsplash.md`), an ordinary picture layer: the full-size pixels are fetched (the plain thumbnail when that fails), read by `readPicture()` of `pg_image_editor_layers.js` (at most 2000 px, PNG or JPEG, as `addPicture()`), so its src is a `data:` address and a save keeps it as the site's own `files` row.
- `M.openverseLayer()`: middle of the view, at most 60 % of it, `fileName` and `alt` the title, `credit` {source `openverse`, title, creator, creatorUrl, license, licenseUrl, page}.
- Its panel (the picture type's `panel`, first; the frame type's too, for the frame Crop on a canvas makes of it, `image-editor-canvas-crop.md`) shows "Photo by {creator} via Openverse · {licence} · Original page", each linked where the record gave an https address (`M.openverseCredit()`); another source by its names. CC0 and PDM ask for no credit; it is kept as Openverse asks, and so a person can check the source.

## What does a free photo dragged onto a picture frame do?
- It fills the frame, one undo step, with `credit`, `alt` and the title as `fileName`, so the frame's panel shows the credit line (#17441). `placeOpenverse()` asks `frameUnderTile()` at the tile's press, before `takeTileDrop()`, and calls `frameFillFrom()` once the pixels are read. Before, it lay over the frame as a new layer.
- A frame deleted while the photo loads: the photo is a layer at the drop point.
- A click on a tile with a frame only selected adds a layer, as a site picture's tile does; the frame's Choose a picture ends when the Photos mode opens.
- `credited()` (`pg_image_editor_frames.js`) drops `credit` and `alt` when a frame gets another picture or Remove picture. Before, the old photo's credit stayed on the frame.

## What does the panel's content policy need?
- `waf_csp_policy()`'s connect-src lists `https://api.openverse.org` (`waf/waf-csp-builtin-and-reporter.md`); tiles load under img-src `https:`.

## What was seen in a browser?
- On the dev site (2026-12-18, before PP1): the box's search for "desk lamp" gave 20 tiles with their creators' names and More photos, and a picked photo became a picture layer with its credit line in the panel ("Photo by … via Openverse · CC0 · Original page"). The Photos mode's look: the PP1 PR's Screen check.
- Not tried: the save of a canvas holding such a photo, and a 429 from Openverse.

Tests: `tests/image_editor_openverse_test.php` (the examples' address, the kept answer), `tests/image_editor_rail_test.php` (the mode on each profile).
