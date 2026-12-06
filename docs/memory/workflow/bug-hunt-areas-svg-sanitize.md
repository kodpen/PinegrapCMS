---
name: bug-hunt-areas-svg-sanitize
description: The bug hunt of the SVG allowlist sanitizer (pg_svg_sanitize, its callers, the editor's SVG part), 2026-12-06, #13860: what it fixed, the issue it opened, what read clean
---

## What did the hunt read?
- `includes/fn/svg_sanitize.php`, `assets/js/pg_image_editor_svg.js` (it has no sanitizer of its own: every SVG it parses came from the server's `svg_open` / `svg_import`), and the calls in `image_editor.php`, `image_draw.php`, `figma_start.php`, `workspace/canvas_svg.php`, with `tests/svg_sanitize_test.php`.

## What did it fix?
- A root id escaped the style scoping: the root kept its own id, so `<svg id="content">` with `#content div{display:none}` matched the panel's or site's `#content`. The root's id now gets the file prefix when a sheet is kept (`ui/image-editor-svg-sanitize.md`).

## What became an issue?
- #13864: the Artifact Canvas keeps a saved canvas document (`svg` layer `markup`, `svgDefs`, `svgRootId`) without the sanitizer and places it on the stage when the file is reopened, so event handlers run. The fix is in the document store and needs a choice of how.

## What read clean?
- Elements, attributes, `href` (only `#id` and raster `data:`), `url()` forms (unclosed, spaced, quoted, upper case, comment-split), image functions, escapes, `@import` and other at-rules, document types, other namespaces, `<use>` with an outside address, the motion writer's numbers.
- Not fixed, low: a name already carrying another file's `pgsvg-<hex>-` prefix is kept, so a file can style another sanitized SVG on the same page; panel and site ids never carry it.
