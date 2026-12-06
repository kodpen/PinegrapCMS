---
name: bug-hunt-areas-svg-sanitize
description: The bug hunt of the SVG allowlist sanitizer (pg_svg_sanitize and its JavaScript twin): what it found and what read clean
---

## What did the hunt read?
- `includes/fn/svg_sanitize.php`, the sanitize part of `assets/js/pg_image_editor_svg.js` and the calls in the image editor, drawing, Figma start and Workspace canvas.
