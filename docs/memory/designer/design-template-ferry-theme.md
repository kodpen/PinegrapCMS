---
name: design-template-ferry-theme
description: Ferry template 2.0.4: its fonts only under its own look (minimal) and with no look, no pill buttons or badges; what keeps a fixed colour and why
---

## What did 2.0.4 change?
- Its fonts and heading tokens (`--pg-font-heading` Barlow Condensed, `--pg-font-body` Source Sans 3, weights, tracking) are declared only under `[data-pg-look="minimal"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- Buttons and badges lost `rounded-pill` (49 places): the look's `--pg-radius-*` gives every corner now, and the template left the look-wins test's pending list.
- A travel notice's Kind badge was `text-bg-warning` on every kind, General Notice included, so the amber said nothing. It is `bg-primary-subtle text-primary-emphasis` now on the list, the home page and the notice page, where the route beside it took the neutral `bg-body-secondary text-body-emphasis` to stay apart.

## What keeps a fixed colour, and why?
- The e-mail pages keep their inline colours and 6 px button: a mail client reads no theme.
- The alerts, the rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.
- The sailing states on the departures board (`success` on time, `info` boarding, `warning` delayed) and the disruption alert stay the same in every palette.

Related: docs/memory/designer/design-template-ferry.md, docs/memory/designer/design-template-ferry-pages.md, docs/memory/designer/design-template-theme-colours.md
