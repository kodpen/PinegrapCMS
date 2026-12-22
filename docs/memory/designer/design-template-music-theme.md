---
name: design-template-music-theme
description: Music Artist template 2.1.1: Bebas Neue only under its own look (bold) and with no look, no pill buttons or badges, titles in the look's weight; what keeps a fixed colour
---

## What did 2.1.1 change?
- Its fonts and heading tokens (Bebas Neue, Inter, weight 400, tracking) are declared only under `[data-pg-look="bold"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- `.pmu-display`, `.pmu-brand` and `.pmu-date` read `--pg-heading-weight` / `--pg-heading-tracking`. The wide spacing of the brand and the dates suits Bebas Neue alone: `--pmu-brand-tracking` and `--pmu-date-tracking` are set only beside the own fonts, 0 elsewhere.
- Inter also loads 500 and 800, which other looks use in their headings and buttons.
- `rounded-pill` left every button and badge, the merch cards' Add to cart included; the look's radius gives the corner.
- Filled cards with a shadow lost `border-0`: under Paper in the dark theme they melted into the page. The look draws the edge.

## What keeps a fixed colour, and why?
- The ticket states (`text-bg-warning`, `text-bg-success`), the alerts, the rating stars and the comment status (`text-danger-emphasis`) say a status.
- The e-mail pages keep their inline colours and corners: a mail client reads no theme.

Related: docs/memory/designer/design-template-music.md, docs/memory/designer/design-template-theme-colours.md
