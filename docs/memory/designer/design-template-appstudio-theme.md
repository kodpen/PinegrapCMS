---
name: design-template-appstudio-theme
description: App Studio template 1.2.2: fonts only under its own look (glass) and with no look, no pill buttons or badges, card edges from the look, neutral icons; what keeps a fixed colour, what was opened
---

## What did 1.2.2 change?
- Its fonts and heading tokens (`--pg-font-heading`, `--pg-font-body`, weights, tracking) are declared only under `[data-pg-look="glass"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). Inter is loaded up to 800: Layered and Pill set 700 and 800, which fell back to 600.
- No `btn` or `badge` node keeps `rounded-pill`: the look's `--pg-radius-*` gives the corner. It left the look-wins test's pending list.
- Filled cards lost `border-0` (`card shadow-sm`): the look draws the edge, so under Paper in the dark theme a card no longer melts into the page.
- A solid button on a dark ground keeps an edge mixed from its own text colour (`[data-bs-theme=dark] :is(.btn-primary,.btn-secondary)`): several palettes' colours are as dark as the ground.
- `--pg-font-mono` goes with them; `pma-mono` falls back to `--bs-font-monospace`, or under another look the version numbers would take the body font.
- Sample app icons and portraits went from Lavender's violet `ede9fe/3b0764` to the neutral `f1f5f9/334155`: under Royal and Plum they stood out.
- The services page's note was `alert-light`, Bootstrap's fixed grey: now `alert bg-body text-body border`. The about page's skills named a class that does not exist (`text-bg-primary-subtle`): now `bg-primary-subtle`.

## What keeps a fixed colour, and why?
- The hero's green dot means "taking projects"; the rating stars keep `text-warning`, with the rating in words. The e-mail pages keep their inline violet and a 6 px button: a mail client reads no theme.

## What was opened for it?
- Sandbox, every page drawn from the template's own trees in royal, plum, lavender × glass, layered, paper × light, dark at 1440 px and in the first palette at 390 px, scanned with `pg_contrast.js` (1,104 views): no text under its minimum, no sideways scroll, no clipped or broken button, no script error. A scan does not see text on a picture or a gradient.
- By eye: every page once at 1440 px under Paper, the home in all three looks, a few pages at 390 px. Pages whose widget layout only the editor builds (sign-in, password, profile, address book) show no widget there.

## Which tests cover it?
- `tests/design_template_card_edges_test.php` (badge corners, card edges, button edge, weights, neutral samples) and `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-appstudio.md, docs/memory/designer/design-template-theme-colours.md, docs/memory/designer/designer-blocks-appstudio.md
