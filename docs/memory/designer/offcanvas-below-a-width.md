---
name: offcanvas-below-a-width
description: An offcanvas set to "Below LG" (or another width) in Offcanvas Options: a drawer under the width, part of the page from it up; the rules the page and the canvas bring for it
module: designer_fx
---

## Why was it never shown above the width?
- Such an element carries `offcanvas` beside `offcanvas-lg`. Bootstrap's plain `offcanvas` rule holds at every width, so the element stayed off the screen on a wide page, where its opener is usually hidden: its content was seen by nobody.

## What shows it now?
- `pg_offcanvas_responsive_css()`: from the breakpoint up the element stands in the page's flow. The class is doubled in the selector, so it wins over `.offcanvas.offcanvas-start` whatever the order of the stylesheets.
- `pg_offcanvas_responsive_inject()` puts it at the end of the head of a page holding such an element (`get_page_content.php`); no other page and no e-mail gets it.
- The editor's twin is `_SD_OFFCANVAS_RESP` in `style_designer.src.js`, for the canvas and the Preview; a test compares the texts.
- An offcanvas with `offcanvas-lg` alone needs none of it, and an opener's target list offers it too (`_sdDialogTargets()`).

## Tests?
- `tests/offcanvas_responsive_test.php`, `tests/designer_opens_row_test.php`.

Related: docs/memory/designer/designer-dialog-opener.md
