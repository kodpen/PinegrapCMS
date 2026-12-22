---
name: design-template-travel-theme
description: Travel template 2.0.4: its fonts only under its own look (modern-soft) and with no look, no pill buttons or badges; what keeps a fixed colour
---

## What did 2.0.4 change?
- Its fonts and heading tokens (`--pg-font-heading` Poppins, `--pg-font-body` Nunito Sans, weights, tracking) are declared only under `[data-pg-look="modern-soft"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- No button or badge keeps `rounded-pill` (68 places): the header's call to action, hero and region links, tour filters, book and enquiry buttons, the deal cards, the shop's Add to cart, account, staff and inbox buttons, the `$submit` default, statuses, travel style and destination badges, step numbers, comment badges. The look's `--pg-radius-*` gives the corner; Pill, its second look, gives back the round one. It left the look-wins test's pending list.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`) and the comment status (`text-danger-emphasis`) say a status.
- The e-mail pages keep their inline colours: a mail client reads no theme.

Related: docs/memory/designer/design-template-travel.md, docs/memory/designer/design-template-look-wins.md, docs/memory/designer/design-template-theme-colours.md
