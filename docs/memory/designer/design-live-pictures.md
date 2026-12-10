---
name: design-live-pictures
description: Live pictures of templates and designs (the real page in a scaled, script-free frame): the box, the frame queue (two at a time), the template still's browser cache, the preview address
module: design_previews
---

## What is a live picture?
- The real page, not a stored image: a 1280×800 frame scaled into a 16:10 box (`.pg-live-picture`, backend.src.css). No server browser on shared hosting (owner 2026-11-05, `workflow/decisions-made-product-35.md`). The drawings stay as the fallback; stored thumbnails only as a new plan.
- PHP prints only the box: `pg_design_live_picture($src, $opts)` (`includes/fn/design_previews.php`) with `data-src`, an optional `label` (the box gets `role="img"`), `class`, `fallback` HTML (trusted, e.g. `pg_design_thumb_svg()`), `width`/`height` (another size than 1280×800 also sets the box's `aspect-ratio`, so a 390×844 phone picture is tall). No address: `.pg-failed` and the fallback at once.

## What does the browser side do?
- `assets/js/pg_live_picture.js`, bundle `pg_live_picture.min.js` (`window.PGLivePicture`). On load it scans `[data-pg-live-picture]`.
- The frame is made when the box comes into view (IntersectionObserver, 200 px ahead): `sandbox=""` (no script), `tabindex="-1"`, `aria-hidden`, `pointer-events: none` (the box's parent takes the click). ResizeObserver keeps the scale. Its `src` is set before it is inserted: inserted blank, Chrome fires `load` at once.

## How many frames load at once?
- Two (`LIMIT`, #14771): one queue for the page; the next box starts when a frame fires `load` or times out. Boxes in view first, then those within the 200 px margin, each in the order they asked; a box that left the view waits until it comes back. Pure pick: `PGLivePicture.order(items, busy, limit)`.
- `set()` goes through the queue: a waiting box keeps one place (the old address is never loaded); a box still loading finishes, then waits again, since removing a frame does not stop the server's drawing.
- Why (#14762): New design › Template started every visible card at once; shared hosting answered 503, then blocked the operator.
- `.pg-loading` shows a quiet shimmer (none with reduced motion); `.pg-loaded` fades the frame in. No `load` in 12 s: the frame goes, `.pg-failed`, the fallback shows (or a hatched box).
- A 404 page still fires `load` and the sandboxed frame cannot be read, so only a timeout falls back: an address that cannot be drawn should be avoided by the caller (e.g. pages from `pg_design_template_preview_pages()`).
- `PGLivePicture.set(el, src)` swaps a box to another page (another look or palette); `scan(scope)` for markup added later; `fit(el)`.

## How is a template still cached?
- `design_preview.php?template=&still=1`: `Cache-Control: private, max-age=86400` (`PG_DESIGN_TEMPLATE_STILL_MAX_AGE`) and an ETag (`pg_design_template_still_etag()`): template, its edition (file mtime, or a custom template's pages), page, look, palette, theme links, language, site name and e-mail, year, shop, `VERSION`. A match: 304 before drawing (#14771).
- The card's address carries `&v=<stamp>` (`pg_design_template_still_stamp()`, the ETag's parts the address lacks), so a change is a new address, not a day-old still (`workflow/bug-hunt-areas-new-design-template-tab.md`).
- The sandboxed page has an opaque origin: fonts served from the site without CORS would not load; the templates' icons come from jsDelivr (`pg_design_icons_url()`), which sends CORS.

## How is a preview address built?
- `pg_design_preview_address('install'|'panel', $args)`: installer `?install_action=design_preview|design_tour&template=&look=&palette=&local=&page=`, panel `design_preview.php?template=&look=&palette=&tour=1|still=1&v=&page=` (`design-preview-address.md`). Look and palette only when `pg_design_looks()`/`pg_design_palettes()` have them; template and page keys checked by pattern, a bad template gives ''. `page => '{page}'` stays literal for `pg_design_template_preview_html()`'s `$link`.

The tour page: `design-tour-page.md`. Reading one template alone: `design-template-read-alone.md`.
