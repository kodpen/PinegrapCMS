---
name: design-template-salon-theme
description: Beauty Salon template 1.3.1, 1.4.0 and 1.4.2 (fonts under its own look only, no pill buttons or badges): what follows the palette and the look, fixed colours, what was opened
---

## What was fixed?
- Buttons carried `rounded-pill`, a corner no look changes (31 places in the parts, the shop's Add to cart included): removed, the look gives the corner.
- The team page's "No preference?" note was `alert-light border`, the same light grey in light and dark: now `alert-primary`, the palette's tint.
- A team member's sample portrait was `placehold.co` in pinks (`fce7f3/9d174d`): now the neutral `f1f5f9/334155`, as in the Veterinary template.

## What did the second round change (1.4.2)?
- Its fonts and heading tokens (`--pg-font-heading`, `--pg-font-body`, weights, tracking) are declared only under `[data-pg-look="elegant"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- No `btn` or `badge` node keeps `rounded-pill`: the look's `--pg-radius-*` gives the corner. The booking timeline's bars (`pg-salon-seg`) keep their pill: they are a drawing, not a control. It left the look-wins test's pending list.

## What keeps a fixed colour, and why?
- The e-mail button keeps its inline colours and a 6 px corner (1.4.2; it was a pill): a mail client reads no theme. The testimonials' stars keep `text-warning` (the hero's star is primary, with the rating in words); the comment status keeps `text-danger-emphasis`.

## What was opened?
- Step `salon-1` made the fixes above from the classes, without a sandbox. Step `salon-2` (1.4.0) opened the home and its rebuilt pages in the three palettes (plum, rosewood, burgundy), two looks, light and dark: clean ([[design-template-salon-pages]]). It also moved the hero's stars to the palette's primary, a team role off grey to `text-body-secondary`, and the FAQ's primary eyebrow onto the page background.

## Which test covers it?
- `test_salon_follows_the_theme` in `tests/design_template_salon_test.php`: version at least 1.3.1, no button with `rounded-pill` except an inline-styled e-mail one, no `alert-light`, neutral portraits.

Related: docs/memory/designer/design-template-salon.md, docs/memory/designer/design-template-theme-colours.md
