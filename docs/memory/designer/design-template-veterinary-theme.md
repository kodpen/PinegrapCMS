---
name: design-template-veterinary-theme
description: Veterinary template 1.2.0 (veterinary-1): what was fixed so its pages follow the palette and the look, what keeps Bootstrap's red and yellow and why, the test
---

## What was opened?
- The home and the public pages (services, pets, emergency, new clients, health plans, about, location, vets, appointment) in the three suggested palettes (deep-teal, pine, emerald) and the two looks (playful, pill), light and dark, through `design_preview.php` on a sandbox (step `veterinary-1`, #13961).

## What was fixed?
- Buttons carried `rounded-pill`, a corner no look changes: removed, the look gives the corner.
- The emergency boxes (home band, the appointment and vet pages' side box) were `bg-danger-subtle text-danger-emphasis`, the same pink under every palette: now `bg-primary-subtle text-primary-emphasis`, the band's second button `btn-outline-primary` (the template's soft-tint rule gives it the emphasis colour). Their dead `.bg-danger-subtle .btn-outline-danger` rules left the User Styles.
- A vet's sample portrait was `placehold.co` in emerald greens: now the neutral `f1f5f9/334155`.

## What keeps a fixed colour, and why?
- The emergency call (the `btn-danger` button, the `text-danger` phone icon, the account bar's `link-danger` number) keeps Bootstrap's red as the urgent cue, always with the number in words; the rating stars keep `text-warning`, with the rating in words. The e-mails keep their inline colours (a mail client reads no theme).
- Measured after: the band's text 6.15 to 11.9:1 in every pair.

## Which test covers it?
- `test_veterinary_assembly_follows_the_theme` in `tests/design_template_veterinary_assembly_test.php`: version at least 1.2.0, no button with `rounded-pill`, no `bg-danger-subtle`, three tinted emergency boxes, neutral portraits; `test_design_template_fit_pz_fixed_colours` asks for no `.bg-danger-subtle` rule.

Related: docs/memory/designer/design-template-theme-colours.md, docs/memory/designer/design-template-veterinary.md
