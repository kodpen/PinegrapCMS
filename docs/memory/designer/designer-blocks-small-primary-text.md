---
name: designer-blocks-small-primary-text
description: Small text and text links in a ready block never take the bare primary colour (3.43:1 in dark mode without a palette): the class each one takes, what may stay primary, why saved designs keep theirs
---

## Which class does small text in a ready block take?
- The small line above a title (eyebrow) and any other small text: `text-body-secondary`, never `text-primary`.
- A text link: `link-body-emphasis`, never `link-primary`.
- Every `assets/js/style_designer_blocks_<family>.js` follows this; a new family does too.

## Why not the primary colour?
- A colour palette lightens its primary in dark mode, plain Bootstrap does not: `rgb(13, 110, 253)` on the dark page `rgb(33, 37, 41)` is 3.43:1, and small text needs 4.5:1. The eyebrow of the Campsite, Construction and Courses blocks was faint there (#18698).

## What may stay in the primary colour?
- An icon and a large figure (24 px, or 18.66 px bold): they need 3:1.
- `text-primary-emphasis`: Bootstrap lightens it in dark mode.

## Does a saved design change?
- No. The class is markup, copied into the page when the block is dropped, and no upgrade step rewrites it: such a page keeps the primary line until the class is changed on the element or the block is dropped again. Only a block's CSS rules are corrected in saved designs (`block-rule-fixes.md`).

Related: docs/memory/designer/designer-blocks-drawing-faults.md, docs/memory/designer/designer-block-theme-colours.md, docs/memory/designer/designer-block-theme-surfaces.md
