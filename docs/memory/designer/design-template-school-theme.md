---
name: design-template-school-theme
description: Private School template 2.1.1: Nunito only under its own look (playful) and with no look, no pill buttons or chips, titles in the look's weight; what keeps a fixed colour
---

## What did 2.1.1 change?
- Its fonts and heading tokens (Nunito, Inter) are declared only under `[data-pg-look="playful"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- `.psh-display` reads `--pg-heading-weight` and `--pg-heading-tracking`. Inter also loads 700 and 800, which the other looks' headings use.
- `rounded-pill` left every button, badge and chip; the age ladder's chip is `rounded border`.
- Filled cards with a shadow lost `border-0`: under Paper in the dark theme they melted into the page. Pill and Layered draw only a shadow, so in the dark theme the event and quote cards still show a faint edge there.

## What keeps a fixed colour, and why?
- "Mark as done" (`btn-success`), the alerts, the rating stars and the comment status (`text-danger-emphasis`) say a status.
- The e-mail pages keep their inline colours and corners: a mail client reads no theme.

Related: docs/memory/designer/design-template-school.md, docs/memory/designer/design-template-theme-colours.md
