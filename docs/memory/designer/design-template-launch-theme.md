---
name: design-template-launch-theme
description: Launch template 2.1.1: fonts only under its own look (minimal), no pill buttons or badges, card edges from the look, readable camera band, neutral pictures
---

## What did 2.1.1 change?
- Its fonts and heading tokens (`--pg-font-heading`, `--pg-font-body`, weights, tracking) are declared only under `[data-pg-look="minimal"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). Inter is loaded up to 800: Layered and Pill set 700 and 800, which fell back to 600.
- No `btn` or `badge` node keeps `rounded-pill`: the look's `--pg-radius-*` gives the corner. It left the look-wins test's pending list.
- Filled cards lost `border-0` (`card shadow-sm`): the look draws the edge, so under Paper in the dark theme a card no longer melts into the page.
- A solid button on a dark ground keeps an edge mixed from its own text colour (`[data-bs-theme=dark] :is(.btn-primary,.btn-secondary)`): several palettes' colours are as dark as the ground.
- The camera band's words were lost on a bright photo, its eyebrow in the primary colour most: `plx-shade` (User Styles) keeps the shade dark up to where the words start, and the eyebrow is `text-body-emphasis`. On a phone its figures start at the left like the words above them.
- Sample phone pictures and portraits went from Lavender's violet `ede9fe/5b21b6` to the neutral `f1f5f9/334155`.
- The round icon tiles beside a text no longer shrink to an oval (`flex-shrink-0`).

## What keeps a fixed colour, and why?
- The colour swatches show the phone's own finishes; the camera band's shade is black, as it lies on a photo. The e-mail pages keep their inline violet: a mail client reads no theme.

## What was opened for it?
- Sandbox, every page drawn from the template's own trees in berry, royal, lavender × minimal, pill, paper × light, dark at 1440 px and in the first palette at 390 px, scanned with `pg_contrast.js` (1,080 views): no text under its minimum, no sideways scroll, no clipped or broken button, no script error. A scan does not see text on a picture or a gradient.
- By eye: every page once at 1440 px under Paper, the home in all three looks, a few pages at 390 px. Pages whose widget layout only the editor builds (sign-in, password, profile, address book, product, cart, checkout, order) show no widget there.

## Which tests cover it?
- `tests/design_template_card_edges_test.php` (badge corners, card edges, button edge, weights, neutral samples) and `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-launch.md, docs/memory/designer/design-template-theme-colours.md, docs/memory/designer/designer-blocks-launch.md
