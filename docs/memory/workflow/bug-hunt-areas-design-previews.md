---
name: bug-hunt-areas-design-previews
description: Bug hunt of includes/fn/design_previews.php (2026-12-09): live picture box, preview address, tour page, script stripping, ETag; what was checked, the two faults fixed, what was left
module: design_previews
---

## What was read?
- `includes/fn/design_previews.php` whole: `pg_design_live_picture()`, `pg_design_preview_address()`, `pg_design_tour_html()` with its CSS and script, `pg_design_preview_request()`, `pg_design_preview_strip_scripts()`, the ETag helpers, the placeholder; `assets/js/pg_live_picture.js` and `.pg-live-picture` in backend.src.css for the browser side; `tests/design_previews_test.php`.

## What was fixed?
- Script stripping cut a tag in two: inside a tag a value such as `alt="Turn onclick=off"` lost ` onclick=off"` with its closing quote, so the next attribute (the image's `src`) fell into the alt text and the live picture lost the image. Each quoted value is now read whole inside the tag.
- The same stripping missed a handler written with no space before it (`src="a.jpg"onerror="x()"`, `<img/onerror=...>`), which the browser still reads as an attribute: the sandboxed frame logged a console error for each. Those go too.
- `pg_design_preview_etag_matches()` refused the tag a browser sends back behind Apache's compression (`"dp-...-gzip"`, mod_brotli `-br`), so a design page's picture never got its 304 and was rendered again on every view of the editor home. The suffix is now taken off before comparing.

## What was checked and read clean?
- Live picture box: an address with quotes or a data URL is escaped into `data-src` and set by the script through the DOM (no markup is built); a missing or non-array `$opts` gives defaults; width and height are clamped integers. Shown many times on one page: no ids, the script tracks each box.
- Preview address: subfolder sites through `PATH . SOFTWARE_DIRECTORY`; the installer's `?…` address is relative to `install/index.php`; bad template, page, look, palette or language keys are dropped; every built-in template's page and e-mail keys match the address pattern.
- Tour: every text through `lang()`; look and palette names are translated in `design_themes.php`; dark mode from `prefers-color-scheme`; on a screen up to 600 px the bar wraps, the count hides and the phone frame is chosen; the frame's message is taken only from its own window.

## What was left, and why?
- Template page titles in the tour's page list are the template file's own text, not passed through `lang()`; that is how the template files and `pg_design_template_preview_pages()` give them everywhere, not a fault of this file.
