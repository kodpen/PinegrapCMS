---
name: photo-gallery-hunt
description: Bug hunt of the Photo Gallery widget, the classic photo gallery page and the gallery part of Where used (2026-12-19, #16716): what was fixed, what read clean, what was left
module: widgets_photo_gallery
---

## What did the hunt fix?
- Where used listed the gallery pages for a form or comment attachment in a gallery folder, which no gallery shows: it now asks `pg_gal_file_is_photo()` ([[photo-gallery-widget]]).
- Classic page thumbnails were sized by `getimagesize()` of the file directory: a photo in the object store warned and drew at full size. Now `pg_file_image_dimensions()` ([[photo-gallery-classic-page]]).
- Classic system layout: an empty opened album showed no Back link.
- Tests: `tests/photo_gallery_hunt_test.php`. Seen on a sandbox: `photo-gallery-3col`, system layout, 3 columns, 120 px.

## What read clean?
- Access: the chosen top, `?folder_id=` only below the top, never the bin or a binned folder, each widget to its own top, album lists by `check_view_access()` (also `platform/folder-access-readers-hunt.md`).
- Photos: `pg_gal_photo_sql()` in the widget's three queries; both classic layouts filter design and attachment.
- Escaping: widget tokens through `pg_sw_escape_token_values()`; classic alt, title, name, back link with `h()`; lightbox caption set as text.
- `pg_gal_top_folder()` for a gone or binned choice; background render ignores the address; a page with `?folder_id=` is never stored by the page cache (`reason = query`).
- Where used: each page once, binned pages left out (`pg_shared_component_usage()` `binned`), nested components.
- Queries: singular tables, ids cast; a failed query is fatal in `pg_db_run()`, never a silent false.

## What was left?
- The classic page sends a `?folder_id=` outside the gallery to "Access denied" where the widget falls back to the top: both are how each was built, no fault.
- A system layout with 0 columns prints nothing yet Where used still lists it: the page holds the folder; left as it is.
