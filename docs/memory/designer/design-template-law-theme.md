---
name: design-template-law-theme
description: Law Firm template 1.2.1 and 1.3.2 (fonts under its own look only, no pill buttons or badges): what follows the palette and the look, fixed colours, what was opened
---

## What was fixed?
- Buttons lost `rounded-pill`: the form submit (`$submit`, the newsletter's Subscribe too), the comment Send and Edit, the AI summary's two, and Book Online / Book a Consultation in the consultation pages' side boxes. The look gives the corner (corporate 6 px, paper 8 px).
- The notes under the case results and the lawyers were `alert alert-light border`: a fixed light grey. Now `alert bg-body-tertiary border`, the palette's own surface in light and dark.
- The page header's breadcrumb Homepage link was `link-secondary` (the secondary hue, orange in midnight dark). Now `link-body-emphasis`, as Cafe's ([[design-template-cafe-theme]]).
- Sample portraits went from midnight's indigo `e0e7ff/1e3a8a` (the same in ink-sand and nordic) to the neutral `f1f5f9/334155`.

## What did the second round change (1.3.2)?
- Its fonts and heading tokens (`--pg-font-heading`, `--pg-font-body`, weights, tracking) are declared only under `[data-pg-look="corporate"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- No `btn` or `badge` node keeps `rounded-pill`: the look's `--pg-radius-*` gives the corner. The step numbers are badges too: their corner is the look's. It left the look-wins test's pending list.

## What keeps a fixed colour, and why?
- The rating stars keep `text-warning`, with the rating in words. The e-mail pages keep their inline colours (`#1e3a8a`, `#4b5563`, `#dbeafe`): a mail client reads no theme. The template's two fonts show under its own look (corporate) and with no look only.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-law&page=<key>&look=<look>&palette=<palette>`, dark by `data-bs-theme="dark"` and `prefers-color-scheme`: home, practice, area_corporate, lawyers, results, fees, about, faq, careers, consultation, contact, blog, each in ink-sand, nordic, midnight × corporate, paper × light, dark, at 1440 and 390 px (288 loads), scanned with `pg_contrast.js`: no text under its minimum before or after, no sideways scroll, no PHP warning, no page error.
- Seen by eye: home nordic/paper light 1440, lawyers midnight/corporate dark 1440 (the indigo portraits and the orange breadcrumb were found there).

## Which test covers it?
- `test_law_template_follows_the_theme` in `tests/design_template_law_assembly_test.php`: version at least 1.2.1, no pill button outside an e-mail, no `alert-light`, neutral portraits, the breadcrumb link.

Related: docs/memory/designer/design-template-law.md, docs/memory/designer/design-template-theme-colours.md, docs/memory/designer/designer-blocks-law.md
