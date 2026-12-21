---
name: design-template-skiresort-theme
description: Ski Resort template 1.1.1: fonts, title weights only under its own look (minimal), corners, card lines from the look, the blue runs' mark always blue, the account card readable
---

## What did 1.1.1 change?
- Its fonts and heading tokens stand only under `[data-pg-look="minimal"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants ([[design-template-look-wins]]); so do the weights and tracking drawn for them (`h1` to `h6`, `psk-display`, `psk-brand`). A title carries no `fw-bold` / `fw-semibold`: any other look gives its own weight.
- No `btn` or `badge` keeps `rounded-pill` (18 places).
- White cards lost `border-0 shadow-sm`: the line and the shadow are the look's. Under Paper, which has no shadow, they had no edge at all on a white page.
- The account card on My Account was `psk-hero text-bg-primary`: white text on the pale sky gradient, unreadable in light. Now `psk-hero` with a border and the body's colour. A contrast scan skips text on a gradient: look at it.
- The blue runs' mark was `text-primary`, so it turned brown or grey with the palette. `psk-blue` is Bootstrap's blue, lighter on a dark page: piste colours are a sign, as the green, red and black ones.
- A lift's status badge broke its icon and its word onto two lines on the conditions page: `text-nowrap flex-shrink-0`.
- A day's number in the event cards takes the look's heading weight. The snow band's columns are 7 and 5, so its buttons stand side by side.
- Notes were `alert-secondary`, a dirty grey slab where the second colour is near black: now `alert bg-body-tertiary border`. The breadcrumb's Homepage link is `link-body-emphasis`, not the second hue.
- The contact page's note was `alert-warning` though it warns of nothing: now `alert-primary`. Sample portraits went from sky blue to the neutral `f1f5f9/334155`. The staff page no longer runs 12 px past a phone screen.

## What keeps a fixed colour, and why?
- Rating stars (`text-warning`, with the rating in words), the comment status, the Sent and New Account alerts, the lift status badges, the piste marks, and the e-mail pages' inline colours: a status, or a mail client that reads no theme.

## What was opened?
- Sandbox, every page but the e-mails drawn from the template file with the site's stylesheets and `data-pg-look` set, in nordic, royal, sky x minimal, layered, pill and no look x light, dark at 1440 px (1st palette, light, at 390 px), scanned with `pg_contrast.js` for contrast and for sideways scroll: clean. Read by eye: every public page in two looks, home and inner pages at 390 px.

## Which tests cover it?
- `tests/design_template_look_type_test.php` (weights, cards, titles, notes, the blue mark, the account card) and `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-skiresort.md, docs/memory/designer/design-template-look-wins.md
