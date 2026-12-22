---
name: design-template-bakery-theme
description: Bakery template 1.2.1: its fonts only under its own look (organic) and with no look, no pill buttons, badges or chips, neutral sample portraits; what keeps a fixed colour
---

## What did 1.2.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Playfair Display, `--pg-font-body` Nunito Sans) are declared only under `[data-pg-look="organic"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- No button or badge carries `rounded-pill`; the look's `--pg-radius-*` gives the corner. The sponge and filling chips on the cakes page are `rounded border`, so they follow it too.
- The e-mails' button went from a 999px inline radius to 6px, as the other templates' e-mails.
- The sample portraits (`placehold.co`) are neutral (`f1f5f9/334155`), not rose: a picture's address cannot follow the palette.
- The footer's opening hours are a `span` inside the contact line's `p`. As a `div` the browser closed the `p` before it, and the hours fell under the clock icon at a bigger size. The hours are in the text font: with `pbk-price` one line mixed two fonts.

## What keeps a fixed colour, and why?
- The e-mail pages keep their inline rose: a mail client reads no theme.
- The rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.

Related: docs/memory/designer/design-template-bakery.md, docs/memory/designer/design-template-bakery-home.md, docs/memory/designer/design-template-theme-colours.md
