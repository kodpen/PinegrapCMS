---
name: design-template-museum-theme
description: Museum template 2.1.1: Fraunces only under its own look (editorial) and with no look, no pill buttons or badges, titles in the look's weight; what keeps a fixed colour
---

## What did 2.1.1 change?
- Its fonts and heading tokens (Fraunces, Work Sans) are declared only under `[data-pg-look="editorial"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- `.pmz-display` reads `--pg-heading-weight` and `--pg-heading-tracking`.
- `rounded-pill` left every button and badge; the look's radius gives the corner.
- Filled cards with a shadow lost `border-0`: under Paper in the dark theme they melted into the page. The look draws the edge.

## What keeps a fixed colour, and why?
- The alerts, the rating stars and the comment status (`text-danger-emphasis`) say a status.
- The e-mail pages keep their inline colours and corners: a mail client reads no theme.

## Where do the trail's round numbers get their colour?
- From the Museum blocks' own rule `.pg-museum-no` (`style_designer_blocks_museum.js`), not from the template ([[designer-blocks-museum]]).

Related: docs/memory/designer/design-template-museum.md, docs/memory/designer/design-template-theme-colours.md
