---
name: design-template-construction-theme
description: Construction template 2.1.1: fonts and corners from the look, Inter 700 and 800, stage badges on the palette, card edges, dark theme marks; what stays square; what was opened
---

## What did 2.1.1 change?
- Its fonts and heading tokens stand only under `[data-pg-look="bold"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants, `--pg-brand-weight` with them. `pcn-display` and `pcn-brand` take `--pg-display-weight` / `--pg-brand-weight`, so another look's weight reaches the titles ([[design-template-look-wins]]).
- No `btn` or `badge` node keeps a fixed corner. It left the look-wins test's pending list.
- Cards lost `border-0`, the feature tiles became `card`s: the look draws the edge. With `border-0` Paper's cards had none and Bold's hard shadow stood without its outline.
- Sample portraits are the neutral `f1f5f9/334155`, the breadcrumb's Homepage link `link-body-emphasis`.
- Its Inter was loaded to 600 only, and Layered and Pill name Inter for their 700 and 800 headings, which came out thin: the font list has 700 and 800 too.
- The stages of a project on site: Done is the primary's tint, On site now the filled primary, Coming next `bg-body-secondary`. On site now was `text-bg-warning`, the same yellow in every palette and beside Amber's Done the same colour twice.
- The progress bar lost `rounded-0`: the look gives its corner.

## What stays square under every look?
- The site board, its photograph, the barrier stripe and the neighbour notice: they draw a board and a sheet, not a control.

## What holds the dark theme?
- The stripe, the progress bar and the stage marks (`pcn-mark`) and the hero's bar take `--pg-primary-line`: in Ink and Sand they were unseen. Without a palette the marks take the light `--bs-primary-text-emphasis`, so the template sets the Done tick's fallback to the page's dark ground (6.39:1; the block's white is 2.42:1).
- An ink primary or second colour is as dark as the page: `.btn-primary`, `.btn-secondary` and the filled badges carry the palette's line colour (`--pg-primary-line`, `--pg-secondary-line`) as their edge.
- A look without card outlines (Pill, Layered) draws a card by its shadow, which a dark page swallows: on the page background a card is 5% lighter (`--bs-card-bg`), on a grey band it keeps the page's colour.
- A text box takes `--pg-radius-lg` at most: Pill rounds a field fully, which draws a tall one as an oval.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`, with the rating in words), the comment status (`text-danger-emphasis`), the e-mails' inline amber: a mail client reads no theme.

## What was opened?
- Sandbox, the templates' own preview markup of every page (the private ones and those with an unfilled starter widget too; the widget itself is not drawn there), with `data-pg-look`, `data-bs-theme`, the look's and the palette's stylesheet set in the browser: ink-sand, terracotta, amber × bold, layered, paper (far), light and dark, 1440 and 390 px, scanned with `pg_contrast.js` and for sideways scroll, clipped headings and wrapped buttons: none left. The pages were then looked at by eye.

## Which tests cover it?
- `tests/design_template_theme_pass_photo_forum_test.php`, shared with photo, wedding and forum.

Related: docs/memory/designer/design-template-construction.md, docs/memory/designer/design-template-construction-pages.md, docs/memory/designer/design-template-theme-colours.md
