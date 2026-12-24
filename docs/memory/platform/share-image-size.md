---
name: share-image-size
description: Share pictures (og:image, Twitter card, record JSON-LD image) wider than 1,440 px go out at their ?w=1440 copy with its size; feeds keep the original
---

## Which address does a share picture go out at?
- A site file wider than 1,440 px: its 1,440 px copy (`photo.jpg?w=1440`, made by get_file.php, `image-derivatives.md`) with the copy's width (1,440) and height (rounded to scale).
- `pg_og_image_share_copy()` in `includes/fn/seo.php` decides; it runs once on the final `og:image` in `get_page_content.php` (the Twitter card reads the same picture) and on the record's JSON-LD `image`.
- Anything else goes out as it came: a typed address, an unmeasured or narrower file, an address with a query.

## Which pictures can have the copy?
- Only one built from a files row: `pg_og_image_from_file_row()` marks `derivatives` when the type is raster (`pg_image_derivative_source_ok()`) and the file is not a form or comment attachment (`files.attachment = 1`). A record's uploaded media keeps its original here, though a photo of an image field has copies (`form-photo-small-copies.md`).

## Why?
- A running site has no upload size cap (a new one caps at 2,560 px); chat apps drop a share picture of several megabytes.

## Do feeds use it?
- No: an RSS enclosure's `length` is the original file's size, so feeds name the original.
- PR #12840 (plan structured-data-feed-quality, step IM1); test `tests/seo_share_image_size_test.php`.
