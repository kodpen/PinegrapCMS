---
name: design-template-campsite-theme
description: Campsite template 2.1.2: its fonts only under its own look (elegant) and with no look, no pill buttons or badges; what keeps a fixed colour
---

## What did 2.1.2 change?
- Its fonts and heading tokens (`--pg-font-heading` Bitter, `--pg-font-body` Source Sans 3, weights, tracking) are declared only under `[data-pg-look="elegant"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- Buttons lost `rounded-pill` (47 places) and badges lost it too (9 places): the look's `--pg-radius-*` gives every corner now. The template left the look-wins test's pending list.
- No colour changed: its brand colours were already palette classes and tokens.

## What keeps a fixed colour, and why?
- The e-mail pages keep their inline colours and radii: a mail client reads no theme.
- The rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.

Related: docs/memory/designer/design-template-campsite.md, docs/memory/designer/design-template-campsite-pages.md, docs/memory/designer/design-template-theme-colours.md
