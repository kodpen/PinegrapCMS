---
name: design-template-coworking-theme
description: Coworking template 2.1.1: its fonts only under its own look (modern-sharp) and with no look, no pill buttons or badges; what keeps a fixed colour and why
---

## What did 2.1.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Space Grotesk, `--pg-font-body` Inter, weights, tracking) are declared only under `[data-pg-look="modern-sharp"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- Buttons and badges lost `rounded-pill` (15 places): the look's `--pg-radius-*` gives every corner now, and the template left the look-wins test's pending list.

## What keeps a fixed colour, and why?
- The e-mail pages keep their inline colours and 6 px button: a mail client reads no theme.
- The alerts, the rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.

Related: docs/memory/designer/design-template-coworking.md, docs/memory/designer/design-template-coworking-pages.md, docs/memory/designer/design-template-theme-colours.md
