---
name: designer-blocks-small-primary-text
description: Small text and text links in a ready block never take the bare primary colour (3.43:1 in dark mode without a palette): the class each one takes, what may stay primary, why saved designs keep theirs
---

## Which class does small text in a ready block take?
- The small line above a title (eyebrow) and any other small text: `text-body-secondary`, never `text-primary`.
- A text link: `link-body-emphasis`, never `link-primary`.
- Every `assets/js/style_designer_blocks_<family>.js` and the general blocks in `createFromPalette()` of `style_designer.src.js` follow this (#18711), and `tests/designer_blocks_small_text_test.php` reads them all, a new family's too.
- A name, amount or short figure that must stand out (a shelf mark, "−$36", the zoo's slot time on grey, a price list's price): `text-body-emphasis`.

## Why not the primary colour?
- A colour palette lightens its primary in dark mode, plain Bootstrap does not: `rgb(13, 110, 253)` on the dark page `rgb(33, 37, 41)` is 3.43:1, and small text needs 4.5:1. The eyebrow of the Campsite, Construction and Courses blocks was faint there (#18698).

## What may stay in the primary colour?
- An icon and a large figure (24 px, or 18.66 px bold) on the page or a card: they need 3:1. On a grey band (`bg-body-tertiary`) the primary is 2.96:1, so a figure there is `text-body-emphasis`.
- `text-primary-emphasis`: Bootstrap lightens it in dark mode.
- The brand of a general navigation bar (`navbar-brand fw-bold text-primary`, [[designer-block-theme-colours]]).

## Is an outline button readable there?
- Not without a palette: `btn-outline-secondary` is 3.29:1 on the dark page, 2.84:1 on grey; `btn-outline-primary` 3.43:1. No ready block writes one ([[designer-blocks-outline-buttons]]).

## Do the design templates have the fault?
- No: they carry a palette. Campsite, Construction and Courses, drawn as installed at 390 and 1440 px, had no text under its minimum in either mode. A measuring page must load `assets/css/themes/`: without it the texts read in Bootstrap's blue.

## Does a saved design change?
- No. The class is markup, copied into the page when the block is dropped, and no upgrade step rewrites it: such a page keeps the primary line until the class is changed on the element or the block is dropped again. Only a block's CSS rules are corrected in saved designs (`block-rule-fixes.md`).

Related: docs/memory/designer/designer-blocks-drawing-faults.md, docs/memory/designer/designer-block-theme-colours.md, docs/memory/designer/designer-block-theme-surfaces.md
