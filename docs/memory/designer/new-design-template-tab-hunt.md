---
name: new-design-template-tab-hunt
description: Bug hunt of New design › Template (2026-12-10): live picture queue, the still's cache and its address stamp, design_preview.php; one fix, what read clean, what is left
module: design_previews
---

## Which area was it?
- New design › Template after #14771: `assets/js/pg_live_picture.js` (the queue of two), `design_preview.php` (the still's ETag and 304), `includes/fn/design_previews.php`, the gallery in `includes/designer_screen.php`, and in `includes/fn/designer.php` only `pg_design_template()`, `pg_design_templates_light()` and `pg_design_template_thin()`.

## What was fixed?
- A still is kept a day without asking (`PG_DESIGN_TEMPLATE_STILL_MAX_AGE`), so its ETag was never asked within the day: after the site's name or e-mail changed, the panel language changed or an update brought a new template edition, the cards showed the old pictures for up to a day.
- Now the card's address carries `&v=<stamp>` (`pg_design_template_still_stamp()`, pure; `pg_designer_template_still_stamp()` reads the template's version and file time, language, site name and e-mail, year, shop, the drawing code's edition, `VERSION`); `pg_design_preview_address()` takes it as `stamp`, on a still only. A change is a new address; look and palette were in it already. The picker's script adds look and palette after it, so its twin address still equals the card's own.

## What was read and found clean?
- The queue: two at a time, boxes in view first, `set()` during a load, a theme picked twice quickly, a box out of view waiting, the 12 s fallback, the address set before the frame enters the page.
- A deleted card whose frame is loading keeps its place until the 12 s timeout: kept on purpose, the server still draws the page (`designer/design-live-pictures.md`).
- The ETag's inputs, the 304 before drawing, the access check before it, a 404 after the ETag header (no-store wins), the thinned list (no caller needs trees or `preview_pages(..., true)` from it).
- Sandbox, 1440 and 390 px: 56 cards, every address with its stamp, the first redraw loads nothing twice, at most two in flight, no console error.

## What is left?
- A shipped template's edition is its main file's time; its pages in the folder beside it (`includes/design_templates/<id>/`) are not in the stamp or the ETag. Releases change `VERSION`, so only a checkout updated within one version (dev) can show an old still for a day.
- A site's own look or palette edited in place is in the ETag (theme links) but not in the stamp; the picker offers only the built-in ones, a custom template made in its own look could show the old colours for a day.
