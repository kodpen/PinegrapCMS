---
name: design-template-carrental-theme
description: Car Rental template 2.1.2: fonts and title weights only under its own look (modern-soft), corners, card lines and shadows from the look, the header on one row; what keeps a fixed colour
---

## What did 2.1.2 change?
- Its fonts and heading tokens stand only under `[data-pg-look="modern-soft"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants ([[design-template-look-wins]]); so do the weights and tracking drawn for them (`h1` to `h6`, `pcr-display`, `pcr-brand`). A title carries no `fw-bold` / `fw-semibold`: any other look gives its own weight.
- Inter also loads 700 and 800: Pill, Layered and Paper set their titles in it or use its bold, and with 600 as the heaviest the hero lost its weight.
- No `btn` or `badge` keeps `rounded-pill` (40 places).
- White cards lost `border-0 shadow-sm`: the line and the shadow are the look's. Under Paper, which has no shadow, they had no edge at all on a white page.
- The hero's trip slip (`pcr-slip`) takes the look's line, and a line of its own on a dark page, where it melted into the background beside the picture.
- The header stands on one row at 1440 px in Turkish too (`pcr-nav` a shade smaller from 1400 px); the menu fell under the name before.
- Notes were `alert-secondary`, a dirty grey slab where the second colour is near black: now `alert bg-body-tertiary border`. The breadcrumb's Homepage link is `link-body-emphasis`, not the second hue.
- The contact page's note was `alert-success` though it says no status: now `alert-primary`. Sample portraits went from amber to the neutral `f1f5f9/334155`.
- Links in a comment card and link buttons in a page header take the tinted primary (Amber was at 4.49:1). The car page's details no longer run 12 px past a phone screen (`gx-4 gx-lg-5`).

## What keeps a fixed colour, and why?
- Rating stars (`text-warning`, with the rating in words), the comment status, the Sent and New Account alerts, and the e-mail pages' inline colours: a status, or a mail client that reads no theme.

## What was opened?
- Sandbox, every page but the e-mails drawn from the template file with the site's stylesheets and `data-pg-look` set, in nordic, royal, amber x modern-soft, layered, pill and no look x light, dark at 1440 px (1st palette, light, at 390 px), scanned with `pg_contrast.js` for contrast and for sideways scroll: clean. Read by eye: every public page in two looks, home and inner pages at 390 px.

## What did 2.1.3 correct (#17763)?
- The booking e-mails say "Araç rezervasyon talebi": keys of their own ("We received your car booking request", "A new car booking request", "Booking request not found"), since the shared ones read "randevu", an appointment. The figures 24/7 and 4.8 pass `lang()`. Test: `test_carrental_turkish_figures_and_booking_words`.

## Which tests cover it?
- `tests/design_template_look_type_test.php` (weights, cards, titles, notes) and `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-carrental.md, docs/memory/designer/design-template-look-wins.md
