---
name: picture-text-server-layers
description: A translated cover with a picture layer (a 3D drawing, a photo) drawn by the server with nobody there: which files, what waits for a panel, time and size, how near to a browser
module: picture_server_draw
---

## Which picture layers does the server draw for a language's picture?
- One whose address names a PNG, JPEG or WebP of this site that every visitor may open: `pg_picture_tr_server_picture()` hands `pg_image_draw_plan()` its local path. `pg_file_open_to_everyone()` is asked at each drawing, never kept from the save (architect, 2026-12-27; #22019).
- Until then every picture layer waited for an open panel, for fear of a reader's rights, though each visitor sees its pixels on the source.

## What still waits for a panel?
- A closed or missing file, an SVG (also one named .png), a GIF or AVIF, another site's address: nothing is fetched. A crop, a filter or another field the server does not know.
- A canvas kept as a photo (words over a JPEG), and an animation with a picture layer.

## What of a slow or large picture?
- The limits are `pg_image_draw_limits()`'s: 12 MB, 16 megapixels, 8 s. Past the size it is not begun; past the time the drawing throws between two layers. Either way the row is left and the next goes on.
- Only a run that died (its marker file stayed) pauses the server's drawing for a day. One layer is not cut short: it may run past the 8 s.

## How near, how fast?
- 1200 x 630, a 1600 x 840 PNG under two texts, Imagick 6.9 on PHP 8.3, nobody signed in (2026-12-27): 1.9 s; 1.35 % of the pixels off a browser's by more than 8, at the edges of letters and shapes.

Tests: `tests/picture_translation_server_test.php`.
Related: docs/memory/core/picture-text-auto-server.md, docs/memory/platform/image-server-draw.md
