---
name: designer-preview-theme-file
description: The theme file (Settings → Theme file) in the Studio's Preview window and in what is drawn from the same document: where _sdPreviewDocHtml() writes it, and which callers carry it
---

## Does the Studio's Preview load the design's theme file?
- Yes: `_sdPreviewDocHtml()` writes it as the last stylesheet of the head, after the design's own, as the page does (`designer-canvas-theme-order.md`). Which file that is comes from `_sdThemeInUse()`, as on the canvas.
- A design without a theme file gives the same document as before, byte for byte.

## What was the symptom?
- A design on a starter theme or on a theme of the site's own looked otherwise in the Preview window than on the canvas and on the page: the Preview printed no theme file at all.

Related: docs/memory/designer/designer-canvas-theme-order.md, docs/memory/designer/block-bars-theme-height.md, docs/memory/designer/legacy-design-theme.md
