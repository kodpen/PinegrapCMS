---
name: design-template-florist-theme
description: Florist template 2.1.1: its fonts only under its own look (organic) and with no look, no pill buttons or badges; what keeps a fixed colour and why
---

## What did 2.1.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Cormorant Garamond, `--pg-font-body` Nunito Sans, weights, tracking) are declared only under `[data-pg-look="organic"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- Buttons and badges lost `rounded-pill` (72 places): the look's `--pg-radius-*` gives every corner now, and the template left the look-wins test's pending list.
- The subscription plan card builds its button class in PHP (`parts.php`); it wears the look's corner as well.

## What keeps a fixed colour, and why?
- The e-mail pages keep their inline colours and 6 px button: a mail client reads no theme.
- The alerts, the rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.

Related: docs/memory/designer/design-template-florist.md, docs/memory/designer/design-template-florist-pages.md, docs/memory/designer/design-template-theme-colours.md
