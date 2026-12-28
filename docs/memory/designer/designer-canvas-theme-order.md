---
name: designer-canvas-theme-order
description: Where the canvas puts the design's theme file (#sd-custom-theme) among the stylesheets, as the live page does, and what keeps it there when the design opens or its assets change
---

## Where does the page load the theme file, and the canvas?
- Last of all stylesheets: `get_page_content.php` prints it before `</head>`, after Bootstrap, the look and palette, the asset rows, `pg-page-css` and `pg-user-styles`. A rule both set is decided by the theme file.
- The canvas keeps the same order (#21277): `#sd-custom-theme` is the last stylesheet of its head. The HTML tab's frame rows (`_sdPageFrameRows()`) list it there too.

## What keeps it last?
- Every stylesheet the canvas adds goes through `_sdCanvasSheetAdd(el)`: it is put ahead of the theme link, or at the end while there is none. A new kind of canvas stylesheet uses it too, never `head.appendChild()`.
- The link itself is never moved: a moved `<link>` loads its file again and the canvas is unstyled in between.
- `applyAssetsToIframe()` puts `pg-user-styles` back behind the design's other sheets; the theme link after it does not count as one.

## What was the symptom?
- A design opened with a theme file had the link in the head before its asset rows came, so Bootstrap loaded after it and won: on `theme-blue.css` 20 of 79 computed values of a figures block differed from the page. Choosing the theme again put it right until the next opening.
- Left on purpose after the change: the canvas body's own `min-height`.

## What does the Preview do?
- The same: `_sdPreviewDocHtml()` writes the theme file as the last stylesheet of the head (`designer-preview-theme-file.md`).

## Tests?
- `tests/designer_canvas_theme_order_test.php`: the helpers run under Node over a stand-in head, the rows of the HTML tab.

Related: docs/memory/designer/designer-preview-theme-file.md, docs/memory/designer/legacy-design-theme.md, docs/memory/designer/designer-canvas-page-parity.md
