---
name: design-template-veterinary-theme
description: Veterinary template 1.2.0 and 1.3.1: what was fixed so its pages follow the palette and the look (fonts only under playful, no pill corner), what keeps Bootstrap's red and yellow and why, the test
---

## What was opened?
- The home and the public pages (services, pets, emergency, new clients, health plans, about, location, vets, appointment) in the three suggested palettes (deep-teal, pine, emerald) and the two looks (playful, pill), light and dark, through `design_preview.php` on a sandbox (step `veterinary-1`, #13961).

## What was fixed?
- Buttons carried `rounded-pill`, a corner no look changes: removed, the look gives the corner.
- The emergency boxes (home band, the appointment and vet pages' side box) were `bg-danger-subtle text-danger-emphasis`, the same pink under every palette: now `bg-primary-subtle text-primary-emphasis`, the band's second button `btn-outline-primary` (the template's soft-tint rule gives it the emphasis colour). Their dead `.bg-danger-subtle .btn-outline-danger` rules left the User Styles.
- A vet's sample portrait was `placehold.co` in emerald greens: now the neutral `f1f5f9/334155`.

## What did 1.3.1 change?
- Its fonts and heading tokens (Nunito / Nunito Sans) are declared only under `[data-pg-look="playful"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- `rounded-pill` left the shop's Add to cart (missed in 1.2.0) and every badge: step numbers, species, opening days, state and life stage chips, statuses, the comment badges, the staff badges. The look's `--pg-radius-*` gives every corner; the template left the look-wins test's pending list.

## What keeps a fixed colour, and why?
- The emergency call (the `btn-danger` button, the `text-danger` phone icon, the account bar's `link-danger` number) keeps Bootstrap's red as the urgent cue, always with the number in words; the rating stars keep `text-warning`, with the rating in words. The e-mails keep their inline colours (a mail client reads no theme).
- Measured after: the band's text 6.15 to 11.9:1 in every pair.

## Why does the footer's hours line hold only inline elements?
- A `<div>` stood in its `<p>`; the browser closes the paragraph there, so the hours fell under the clock icon instead of beside it on every page. It is a `<span>` now (1.4.1, PR #17768; `test_veterinary_footer_paragraphs_hold_inline_elements`).

## Which test covers it?
- `test_veterinary_assembly_follows_the_theme` in `tests/design_template_veterinary_assembly_test.php`: version at least 1.2.0, no button with `rounded-pill`, no `bg-danger-subtle`, three tinted emergency boxes, neutral portraits; `test_design_template_fit_pz_fixed_colours` asks for no `.bg-danger-subtle` rule.

Related: docs/memory/designer/design-template-theme-colours.md, docs/memory/designer/design-template-veterinary.md
