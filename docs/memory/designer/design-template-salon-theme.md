---
name: design-template-salon-theme
description: Beauty Salon template 1.3.1 (salon-1) and 1.4.0: what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was not opened, the test
---

## What was fixed?
- Buttons carried `rounded-pill`, a corner no look changes (31 places in the parts, the shop's Add to cart included): removed, the look gives the corner. Badges keep their pill.
- The team page's "No preference?" note was `alert-light border`, the same light grey in light and dark: now `alert-primary`, the palette's tint.
- A team member's sample portrait was `placehold.co` in pinks (`fce7f3/9d174d`): now the neutral `f1f5f9/334155`, as in the Veterinary template.

## What keeps a fixed colour, and why?
- The e-mail button keeps its pill and inline colours: a mail client reads no theme. The testimonials' stars keep `text-warning` (the hero's star is primary, with the rating in words); the comment status keeps `text-danger-emphasis`.

## What was opened?
- Step `salon-1` made the fixes above from the classes, without a sandbox. Step `salon-2` (1.4.0) opened the home and its rebuilt pages in the three palettes (plum, rosewood, burgundy), two looks, light and dark: clean ([[design-template-salon-pages]]). It also moved the hero's stars to the palette's primary, a team role off grey to `text-body-secondary`, and the FAQ's primary eyebrow onto the page background.

## Which test covers it?
- `test_salon_follows_the_theme` in `tests/design_template_salon_test.php`: version at least 1.3.1, no button with `rounded-pill` except an inline-styled e-mail one, no `alert-light`, neutral portraits.

Related: docs/memory/designer/design-template-salon.md, docs/memory/designer/design-template-theme-colours.md
