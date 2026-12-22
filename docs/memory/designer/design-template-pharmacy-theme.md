---
name: design-template-pharmacy-theme
description: Pharmacy template 2.1.2: its fonts only under its own look (modern-soft) and with no look, no pill buttons or badges; what keeps a fixed colour and why
---

## What did 2.1.2 change?
- Its fonts and heading tokens (`--pg-font-heading` Lexend, `--pg-font-body` Source Sans 3, weights, tracking) are declared only under `[data-pg-look="modern-soft"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- Buttons and badges lost `rounded-pill` (79 places): the look's `--pg-radius-*` gives every corner now, and the template left the look-wins test's pending list.

## What keeps a fixed colour, and why?
- The e-mail pages keep their inline colours and 6 px button: a mail client reads no theme.
- The alerts, the rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.
- The on-duty and emergency boxes with their call buttons (`danger`) and the reading states on the health checks (`success`, `warning`, `danger`: normal, watch, high) are safety signals: they stay the same in every palette.

Related: docs/memory/designer/design-template-pharmacy.md, docs/memory/designer/design-template-pharmacy-pages.md, docs/memory/designer/design-template-theme-colours.md
