---
name: responsive-images
description: Designer and widget images with srcset/sizes, AVIF/WebP <picture> on the Image element: which images, sizes rule, widget pass, variant swap, version stamp, e-mail strip (loading order: image-loading)
---

## What does a published designer image look like?
- `_render_content_html()` image case: a file of this site's file manager (`pg_img_responsive()`, `includes/fn/image.php`) gets `srcset` of the derivative widths in its own format (`?w=`), the file itself closing the list, and `sizes`. The Image element also gets AVIF/WebP `<source>`s in `<picture data-pg-picture style="display:contents">` (formats this server writes and the settings offer: `pg_image_delivery_formats()`; a format source stops at 1920 px).
- A bare `<img>` (semantic node, or an Image element with `_bare`: `legacy-moved-look.md`) gets only the `srcset`, no `<picture>`: a theme may target `> img`.
- No `<picture>` when the parent styles its direct children (`.row`, `.ratio`: `_pg_parent_styles_children()`, parent stack `_pg_parent_stack()`). In the Image element's own ratio box the `<picture>` is the box child (no display:contents) and the img gets `w-100 h-100`.
- Not touched: external addresses, SVG/GIF/BMP/TIFF, an animated PNG/WebP, attachments but a form's photo (`form-photo-small-copies.md`), `erp-` files, a turning object's views (`turning-object.md`), an image with its own `srcset` (and its own `sizes` wins), an address already asking for a derivative (`?w=`/`?f=`: `pg_img_local_file_name()`).
- `onerror` also drops `<source>`s and `srcset` before the no-image swap (`no-image-placeholder.md`).

## What about widget, carousel and bound images?
- `pg_img_responsive_html()` adds `srcset`/`sizes` (own format, never a `<picture>`) to every `<img>` of a site file without one: on each system widget's output (`_expand_system_widgets()`, not for e-mail: catalog cards, product photos, cart lines with `^^token^^` src filled in), on each shared component at request time, and on the page body at publish (carousel slides, images in texts and custom HTML). One file query per pass (`pg_img_prefetch()`).
- An `<img>` in the text of a `<script>`, `<style>`, `<textarea>` or comment is skipped.
- A bound image's `onerror` drops `srcset` too (its srcset comes after the token is filled). `pg_civ_variants.js` removes `srcset`/`sizes` and `<source>`s before it swaps a variant photo into `src`; the galleries it draws itself print plain `<img>`s (fine until a variant has large photos).

## Why sizes = "(max-width: Npx) 100vw, Npx"?
- N = the file's displayed width (EXIF-oriented). With w descriptors the browser lays out an image with no CSS width at the sizes value; the cap keeps the old layout.
- `auto` first only for a lazy image whose class fills the width (`w-100`, `card-img*`: `pg_img_fills_width()`) and whose height comes from its markup (`height` attr, style `height`/`aspect-ratio`) or its ratio box (`pg_img_height_given()`). Under `auto` the UA sets `contain-intrinsic-size: 300px 150px`: no CSS width gives 300 px wide, no height 150 px tall (#3324, PR #3531).
- Stylesheet heights are not seen (cross-sell cards: no `auto`); `img-fluid`/`img-thumbnail` (height:auto) void a `height` attribute.
- A px width gives `Npx`; on an image that shrinks to its box (`img-fluid`, `img-thumbnail`, `mw-100`: `pg_img_shrinks()`, not in a ratio box) `(max-width: Npx) 100vw, Npx`.

## How does a replaced file reach the page?
- Versioned and fitted at output: `responsive-images-replaced-file.md`.

## What about e-mail?
- `get_page_content()` with `$email` ends with `pg_img_strip_responsive()`: the `<picture data-pg-picture>` is unwrapped and every `srcset`/`sizes` dropped.

## When does a page get it?
- `page_tree_code` is written at publish; older pages get it from Rebuild Page HTML (`docs/memory/designer/page-html-rebuild.md`), run unasked when the formats change. Shared components get it on the next request. A classic page's raw `style_code` HTML is left as written.
- A `-loop.webp` under reduced motion: `ui/image-editor-drawing-3d-loop.md`.
