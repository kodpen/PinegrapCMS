---
name: bug-hunt-areas-canvas-photos-tabler
description: Bug hunt of the stock photos and Tabler icons an agent places on a canvas (2026-12-09, PR_NUMBER): three fixes in canvas_photos.php, what read clean in it and canvas_tabler.php, what is left
---

## Which area was it?
- `includes/workspace/canvas_photos.php` (Openverse and Unsplash search and find, the credit line, the licence filter, the size cap, the picture check, the Unsplash download ping, the kept file) and `includes/workspace/canvas_tabler.php` (the icon list, its names, the stroke width), as `GET /workspace/canvas/photos`, `POST /workspace/messages/{id}/canvas/photo` and the canvas edit's icon add use them. PR_NUMBER.
- Memory: `workspace/agent-canvas-stock-photos.md`, `workspace/agent-canvas-ready-content.md`.

## What was fixed?
- A search page past Openverse's last one (or past the 240 results a keyless caller may page through, page 13 on) answered 503 "The photo source did not answer": Openverse refuses it with 400, read as a dead source. It is now an empty page with `more` false (`ws_canvas_photo_search_read()`).
- Page 50 of a long Unsplash search said `more` true while the route refuses page 51 (422): `more` stops at `ws_canvas_photo_page_max()`, the route's last page.
- An Openverse photo whose title had a dot before a refused extension ("Photo from flickr.com", "config.ini") could never be placed: the kept file "…flickr.com.png" was refused by `pg_upload_name_blocked()` and the route answered 503. The file is named after the title without dots (`ws_canvas_photo_file_stem()`); the layer's `fileName` and `alt` keep the title.

## What was read and found clean?
- Photos: the host check (https, three hosts, no port or user, no redirect followed), an id from the other source (refused by its own id rule or a 404, so 422 on `photo`), the licence filter on find, the credit with no author ("an unknown author"; an Unsplash one without a name shows none, as `M.pictureCredit()`), the Unsplash key only in a header, the download ping only on `api.unsplash.com`.
- Also clean: a full size over the cap falling back to the thumbnail, a body that is no picture, an empty or odd search (trimmed, URL-encoded; Unsplash lists popular photos).
- Tabler: the icon list (no all-digit names that would turn into integer keys), `tabler:` and `ti-` names, the stroke snapped as `tablerWidth()`, the markup's escaping and its repaint, the style refusals.

## What is left?
- Unsplash answers its rate limit with 403, not 429, so a busy Unsplash says "did not answer" rather than "busy"; a 403 is also a revoked key, and the headers that tell them apart are not read: not changed.
