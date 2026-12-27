---
name: designer-preview-theme-file
description: The theme file (Settings → Theme file) in the Studio's Preview window and in what is drawn from the same document: where _sdPreviewDocHtml() writes it, and which callers carry it
---

## Does the Studio's Preview load the design's theme file?
- Yes: `_sdPreviewDocHtml()` writes it as the last stylesheet of the head, after the design's own, as the page does (`designer-canvas-theme-order.md`, #21835). Which file that is comes from `_sdThemeInUse()`, as on the canvas.
- A design without a theme file gives the same document as before, byte for byte.

- The address carries no time stamp: the server sends the file `no-cache`, so the browser asks again on each load, and a stamp would make the live Preview redraw at every check (`_sdLivePreviewWrite()` compares the documents).

## Which drawings from that document carry it?
- All that draw the page: the Preview window and its live redraw, "see it as" and "Check all cases", the Prototype view's page pictures, the Assistant's browser check, Compare's editor-drawn side. None is left without it.
- `_sdPreviewDocHtml()` called without widgets answers the bare markup, with no stylesheets at all, as before.
- Only the Prototype view keeps finished documents: its key (`_sdProtoPicInput()`) holds the theme's address, so another theme file draws the pictures again. A theme edited in place has the same address: the kept document asks the server for the file whenever its picture is drawn again.
- Left: the key holds no look, palette or asset row, so a picture already drawn keeps the old one of those until the Studio is loaded again.

## What was the symptom?
- A design on a starter theme or on a theme of the site's own looked otherwise in the Preview window than on the canvas and on the page: the Preview printed no theme file at all. On `theme-blue.css` 2,817 of 11,625 computed values of a home page differed from the live page; 6 do now, all heights.

## Tests?
- `tests/designer_page_scripts_test.php`: the theme file is the last stylesheet, and the rest of the document is the same without one.

Related: docs/memory/designer/designer-canvas-theme-order.md, docs/memory/designer/block-bars-theme-height.md, docs/memory/designer/legacy-design-theme.md
