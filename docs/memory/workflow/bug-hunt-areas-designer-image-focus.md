---
name: bug-hunt-areas-designer-image-focus
description: Second bug hunt of the designer's image focus (2026-12-08, PR #14372): five fixes in the Focus control, "Set focus" and the focus writers, and what read clean
---

## Which area was it?
- `designer-image-focus`: `assets/js/style_designer_focus.js`, `pg_image_focus.js`, the core's `_sdFocus*()` twins and host in `style_designer.src.js`, `includes/fn/image_focus.php` and the Image's focus print in `includes/fn/designer.php`. Area line in `bug-hunt-areas-10.md`. The first hunt of this area is `designer/designer-image-focus-hunt-fixes.md` (PR #12457).

## What was fixed?
- A background picture with no position: a phone's or a tablet's own focus moved the desktop and tablet picture from the top left to the middle (`--pg-focus-d:50% 50%`), and the control drew its point and frames in the middle while the canvas drew the top left. The fallback is now the top left for a background, the middle for an Image or a video.
- A background picture whose address holds `)` or a quote (a file uploaded before 2026.4.1 as `photo (1).jpg`, an SVG `data:` address) showed a broken picture in the Focus control, and "Set focus" said the whole picture showed. `_sdFocusCssUrl()` reads the address whole.
- A refused write (the page turned read-only, or the element locked, during a drag) left the canvas showing a focus that was never kept: the element is drawn again.
- The one "Every screen" frame stood still during a drag on a phone or a tablet; it now follows the screen shown.
- An Aspect Ratio written `.75` or `4 / .5` gave the frames the typical shapes, not the ratio.
- Tests: `tests/designer_image_focus_test.php`, `tests/designer_image_focus_control_test.php`.

## What was read and found clean?
- `pg_focus_parse()` and its twin on words, order, clamping and junk; the format; the screen by width; the per screen writers and read-back; the style split around `data:` addresses; the site's and editor's Image writers.
- The mode: drag direction, arrows, offsets, the start counter, Escape putting back the inline position, scroll and resize, listeners removed on end.

## What is left?
- Nothing opened as an issue.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/designer-image-focus-hunt-fixes.md
