---
name: design-template-wedding-theme
description: Wedding template 2.1.1: fonts and corners from the look, the invitation card over the photo again, card edges, dark theme lines; what keeps a fixed colour; what was opened
---

## What did 2.1.1 change?
- Its fonts and heading tokens stand only under `[data-pg-look="luxe"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants, `--pg-brand-weight` with them. `pwd-display` and `pwd-brand` take `--pg-display-weight` / `--pg-brand-weight`, so another look's weight reaches the titles ([[design-template-look-wins]]).
- No `btn` or `badge` node keeps a fixed corner. It left the look-wins test's pending list.
- Cards lost `border-0`, the feature tiles became `card`s: the look draws the edge. With `border-0` Paper's cards had none and Bold's hard shadow stood without its outline.
- Sample portraits are the neutral `f1f5f9/334155`, the breadcrumb's Homepage link `link-body-emphasis`.
- The heading serif has one weight: `font-synthesis-weight:none` under the own look.
- The hero's invitation card lies over the photo's lower edge from lg again: its `mt-4` is `!important` and had undone the block's `margin-top:-8rem`. The gap on a phone is the photo's `mb-4 mb-lg-0`; no top margin utility goes on `pg-wedding-invite`.

## What holds the dark theme?
- An ink primary or second colour is as dark as the page: `.btn-primary`, `.btn-secondary` and the filled badges carry the palette's line colour (`--pg-primary-line`, `--pg-secondary-line`) as their edge.
- A look without card outlines (Pill, Layered) draws a card by its shadow, which a dark page swallows: on the page background a card is 5% lighter (`--bs-card-bg`), on a grey band it keeps the page's colour.
- A text box takes `--pg-radius-lg` at most: Pill rounds a field fully, which draws a tall one as an oval.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`, with the rating in words), the comment status (`text-danger-emphasis`), the e-mails' inline greens: a mail client reads no theme.

## What was opened?
- Sandbox, the templates' own preview markup of every page (the private ones and those with an unfilled starter widget too; the widget itself is not drawn there), with `data-pg-look`, `data-bs-theme`, the look's and the palette's stylesheet set in the browser: rosewood, olive, sage × luxe, paper, pill (far), light and dark, 1440 and 390 px, scanned with `pg_contrast.js` and for sideways scroll, clipped headings and wrapped buttons: none left. The pages were then looked at by eye.

## Which tests cover it?
- `tests/design_template_theme_pass_photo_forum_test.php`: the card without a top margin utility too.

Related: docs/memory/designer/design-template-wedding.md, docs/memory/designer/design-template-wedding-pages.md, docs/memory/designer/design-template-theme-colours.md
