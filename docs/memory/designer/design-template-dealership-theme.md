---
name: design-template-dealership-theme
description: Car Dealership template 2.2.3: its fonts only under its own look (corporate) and with no look, no pill buttons or badges, neutral sample portraits; what keeps a fixed colour
---

## What did 2.2.2 and 2.2.3 change?
- 2.2.3: sample mileages are plain digits, as the vehicle widgets print the field ("3,200 km" reads as 3.2 km in Turkish).
- 2.2.3: the electric car's figure is "Driving range"; "Range" alone is a span of values in the language packs.
- Its fonts and heading tokens (Barlow, Inter, weights, tracking) are declared only under `[data-pg-look="corporate"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). `pdl-brand`, `pdl-display` and `pdl-price` read the token, so they take the worn look's heading font.
- Buttons lost `rounded-pill`: the stock finder's New, Used and All Cars, the vehicle list's filter chips, the finance request's calls and Send, the staff page. Badges lost it too: request statuses, step numbers, comment badges, Staff and Staff only. The look's `--pg-radius-*` gives the corner.
- Sample portraits (`$portrait`, parts.php) went from the Cobalt palette's blue `dbeafe/1e3a8a` to the neutral `f1f5f9/334155`, as Marketplace's: under another palette they stood out.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`), the comment status (`text-danger-emphasis`) and the sent and new account notices (`alert-success`, `alert-info`) say a status.
- The e-mail pages keep their inline colours: a mail client reads no theme.

Related: docs/memory/designer/design-template-dealership.md, docs/memory/designer/design-template-look-wins.md, docs/memory/designer/design-template-theme-colours.md
