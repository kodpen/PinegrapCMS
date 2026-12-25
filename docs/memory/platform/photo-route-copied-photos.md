---
name: photo-route-copied-photos
description: Free photos of any source the site may copy (Openverse, Pixabay): the id with its source, how a photo is read again, the hosts, the credit line by names, a photo that needs its credit shown
module: photo_route
---

## What is a free photo's id?
- `source:id` (`openverse:<UUID>`, `pixabay:195893`) for one the Kodpen API gave: two sources may give the same id. A UUID alone for one Openverse itself gave while that address was away, and in proposals older than this.
- `pg_photo_route_id()` checks it (at most `PG_PHOTO_ROUTE_ID` letters; only an Openverse id is put in lower case), `pg_photo_route_same()` tells whether two ids are one photo: an Openverse photo is the same found either way, so a run never shows it twice.
- The outer `source` of the tools and routes stays `openverse`: it means the free photos, `unsplash` the site's own key.

## How is a photo read again?
- The way it was found: `source:id` only through `/photos/use`, a UUID alone only from Openverse. A source closed since then answers 404, and the photo is `missing`, never looked for elsewhere (`ws_canvas_photo_openverse_find()`).
- A photo of the search just made is downloaded from its `full` as it came, without `use`. When that gives no picture it is read again once for fresh addresses, then its small copy is tried (`ws_canvas_photo_bytes()`). One read again for placing (`again`) is not asked a second time.

## Which addresses are used?
- `thumb` and `full` as the answer names them. `full` has to lie on a host of `pg_photo_route_host_allowed()` (Openverse's API, `pixabay.com`, `cdn.pixabay.com`), else the photo is not offered: a new source whose photos are copied needs its host added there.
- The page assistant's card shows `preview` only from those hosts: an operation can come from a proposal written through the API, and any other address would be opened in the reader's browser.

## Who is credited, and how?
- Openverse under CC0 or the Public Domain Mark keeps its own line ("Photo by … via Openverse · CC0 (no rights reserved)"). Any other source or licence is shown by the answer's `source_name` and `license_name`: "Photo by … on Pixabay · Pixabay Content License". The layer keeps them as `sourceName`, `licenseName`; without them there is no line. Server and editor alike (`ws_canvas_photo_credit_line()`, `M.openverseCredit()`).
- `credit_required`: a canvas takes the photo, its layer keeps the credit. A page has no place for a credit beside a picture, so a "Describe it" run leaves the photo out (`pg_site_photos_shown()`) and `place_photo` refuses it.

## How does an open canvas read the pixels?
- From the site: the browser sends the photo's id (action `free_photo`), the server downloads `full` and answers its bytes. No address goes either way, and the panel's connect-src needs no photo host. The assistant's photo goes the same way.
- A `link` photo is the exception (a person's search only): shown from `full` on `images.unsplash.com`, `/photos/use` asked once at the pick, nothing kept as a file.

## Which alternative text does it get?
- Its title. The search words stand in where the title says nothing, and where it is a list of tags ("blossom, bloom, flower"): four short parts between commas, or three in small letters (`pg_site_photos_alt()`). A title that shares no word with the search stays.

## Tests?
- `photo_route_test.php`, `workspace_canvas_photos_test.php`, `site_photos_test.php`, `designer_ai_photo_test.php`, `assistant_canvas_photos_test.php`, `image_editor_openverse_test.php`; no address is called.

Related: docs/memory/platform/photo-route.md, docs/memory/workspace/agent-canvas-stock-photos.md, docs/memory/designer/assistant-page-photo.md
