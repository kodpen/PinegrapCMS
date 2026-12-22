---
name: inline-editor-picture-address
description: Edit mode on a site page: how the inline editor reads a picture's file name for "Edit in Artifact Canvas" (?v=, #, another host), and why a region save leaves the ?v= stamp out
module: image_editor
---

## On which pictures of a page region does "Edit in Artifact Canvas" show?
- On a `.gif`, `.jpg`, `.jpeg` or `.png` of this site: `software.inline_editing.picture_name(address)` (`frontend.src.js`, twin in `frontend.min.js`) gives the file's name, or `''` for no button.
- Every local picture carries `?v=<file's change time>` in the output (`pg_version_assets()`), so the query and the `#` part are cut first and the name decoded after: `%3F` and `%23` belong to the name; a `%` that encodes nothing leaves the name as written.
- A picture of another host (compared with the page's own host, scheme apart), a `data:` picture and an SVG get no button. A file in the object store has the same address as any other file.
- Symptom before: the extension was read as `jpg?v=…`, so the button showed on no local picture.

## Why does a region save drop `?v=`?
- The editor starts from the page's output, so an inline save used to store the stamp: `src="{path}photo.jpg?v=1766390400"`. `software.inline_editing.without_versions()` takes it out of `src` and `href` before `save_region_content.php` is called; the output adds a fresh one.
- Taken out only when it is the stamp's own form: an address of this site whose whole query is `v=` and nine digits or more. `?v=2`, `?w=300&v=…` and other hosts stay.
- Symptoms before, both after one inline save of the region: a picture replaced from the canvas kept showing the old one (`pg_version_assets()` leaves an address with a query alone, and the browser keeps it for a week); a copy saved from the canvas was not put into the page (`pg_update_image_in_content()` compared the file name with the stamp on it; it cuts the query and the `#` part now, so older content works too).

## What is left?
- A region saved inline before this change still holds the stamp: a picture replaced from the canvas shows the old one there until the browser's copy ends or the region is saved inline again. The loader's refetch in `pg_image_editor_includes()` asks only for the bare address (bug issue #17725).
- A `srcset` written by hand into a region keeps its stamp.

Tests: `tests/inline_editor_picture_name_test.php`, `tests/content_image_tag_test.php`. Related: `image-editor-callers.md`, `platform/panel-picture-change-stamp.md`.
