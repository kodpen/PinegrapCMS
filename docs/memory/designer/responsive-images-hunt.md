---
name: responsive-images-hunt
description: Bug hunt of responsive images on published pages (2026-12-13, PR #15343): four faults fixed, the replaced-file issue, what read clean on the sandbox
module: image
---

## What did the hunt cover?
- `pg_img_responsive*`, `pg_image_delivery_formats()`, `pg_img_prefetch()`, `pg_version_srcset()`, the image case of `_render_content_html()`, the e-mail strip and the derivative request in `get_file.php`, on a sandbox designer page at 1,440 and 390 px (1x, 2x, 3x), light and dark.
- The rules themselves: `responsive-images.md`, `image-loading.md`, `image-derivatives.md`.

## What was fixed?
- A lazy `w-100` image with `img-fluid` (the Image element's default) and a `height` attribute got `sizes="auto"`: `img-fluid` sets `height:auto`, which outranks the attribute, so it was drawn 150 px tall (1296x150). `pg_img_height_given()` reads the tag's class now; the image case passes its class.
- A custom HTML block whose script built an image in a double-quoted string (`"<img src='x.jpg'>"`) got a double-quoted srcset written into the string at publish: the script stopped with a syntax error, and a `<textarea>`'s value changed. `pg_img_responsive_html()` skips script, style, textarea and comment text.
- An image whose address already asks for a derivative (`photo.jpg?w=480`, copied from a panel thumbnail) got the file's widths after it: drawn 1296 px wide at 1,440 instead of 480. `pg_img_local_file_name()` refuses a query with `w` or `f`.
- An `img-fluid` image with a pixel width (`width="1000"`) had `sizes="1000px"`: a phone draws it at the column's width but fetched the file for 1000 px at its density (the whole 1600 px file at 3x). It now gets `(max-width: 1000px) 100vw, 1000px` (`pg_img_shrinks()`); layout unchanged.

## What was left?
- Issue #15347: a file replaced by a narrower one keeps its old srcset widths in `page_tree_code` until the page is drawn again; the version stamp changes the addresses, not the widths. On a 2x phone a 1200 px picture replaced by a 600 px one was drawn 244 px wide instead of 366.

## What read clean?
- Site file, external address, SVG, GIF, `erp-` name, an image with its own srcset, a missing file and an empty src (no srcset; the no-image picture after `onerror`, also in a `<picture>` and in a ratio box).
- Names with spaces, Turkish letters, `(`, `+`, `'`, an upper-case `.JPG`, a 95-letter name, a `?v=3` cache buster: derivatives answer 200 and the stamp skips an address that has `v=`.
- EXIF orientation 6: srcset and `sizes` use the turned width (800 of a 2400x800 file); `?w=480` answers 480 wide.
- `<picture>` left out in a `.row`, kept as the box child in a ratio box; the WebP file gets no WebP `<source>`; a 200 px file gets only a WebP `<source>`.
- `get_file.php`: a width above the file or 99999 answers at most the file, `w=0`/`w=abc` the original, `f=avif` WebP where AVIF cannot be written, `f=png` the own format, a missing file 404; a replaced file's derivative is made again and the old one pruned.
- E-mail: no `<picture>`, `<source>`, `srcset` or `sizes`; Rebuild Page HTML runs when the formats offered change (bits 1 and 2 only).
