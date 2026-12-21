---
name: design-template-zoo-theme
description: Zoo template 1.1.2: its green is the palette's primary, zone tones from the palette, fonts only under its own look, no pill buttons or badges; dark bands, fixed colours, what was opened
---

## What did 1.1.2 change?
- Its green was Bootstrap's fixed `success`, the same in every palette. Every class that carried it is now the `primary` one (bands, buttons, links, icons, prices, badges, the shop's Add to cart); the User Styles rules for `success` are gone. Under its first palette (olive) it is the palette's green.
- Its fonts and heading tokens are declared only under `[data-pg-look="organic"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants ([[design-template-look-wins]]).
- No `btn` or `badge` keeps `rounded-pill` or `rounded-circle`; a habitat's tag wears `pzo-chip`, the look's badge corner. Filled cards lost `border-0`: the look draws the edge.
- Notes that say no status (`alert-warning` on the contact page, the new account's `alert-info`) are `alert-primary`; sample portraits are the neutral `f1f5f9/334155`.
- The hero's wash is stronger (26% of the primary), so the band keeps its weight under a muted palette.

## How are the six habitat zones told apart?
- Rainforest `text-bg-primary`, Children's Farm `pzo-tone-farm` (the second colour); `pzo-tone-sun` (the palette's accent, `--pg-accent`, else its own amber), `pzo-tone-ice` and `pzo-tone-reef` (primary mixed with white), `pzo-tone-bush` (second colour mixed with white). Each tone carries its own text colour; the zone is always named in words.

## Why has the dark theme rules of its own?
- A palette's `--bs-primary-bg-subtle` is close to black in dark: the hero, the green bands, the footer and the notes looked like holes in the page. They are the colour mixed into the page's ground (32%, the second colour 40%), with text mixed towards the emphasis colour.
- A solid button keeps an edge; the farm's band takes the lighter tint and its pin an edge.

## What keeps a fixed colour, and why?
- Status and rating: `alert-success` (sent), a conservation level's `bg-danger-subtle`, a held comment's `text-danger-emphasis`, the stars' `text-warning`. E-mails keep inline colours (the button reads the primary where the client can) and a 6 px corner.

## What left the park map?
- The caption said the numbers on the picture match the signs; the sample picture has none ([[design-template-sample-pictures]]). The caption went, the lead now names only the sign. The palette block `zoo-map` still has that caption.

## What was opened?
- Sandbox, 50 pages drawn from the template's own trees, all states shown: olive, pine, forest × organic, pill, paper × light, dark, at 1440 and 390 px, scanned with `pg_contrast.js` (1,800 views; the staff page ran 12 px past a phone and was narrowed): nothing under its minimum, no sideways scroll, no clipped or wrapped button.
- Starter widgets (sign-in, cart, checkout, order, calendar, product detail, profile) are not drawn this way.

## Which test covers it?
- `tests/design_template_zoo_theme_test.php`; the pins in `design_template_zoo_test.php`.

Related: docs/memory/designer/design-template-zoo.md, docs/memory/designer/design-template-theme-colours.md, docs/memory/designer/design-template-contrast-planetarium-zoo.md
