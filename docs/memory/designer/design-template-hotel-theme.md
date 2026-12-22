---
name: design-template-hotel-theme
description: Hotel template 2.1.2: its fonts only under its own look (elegant) and with no look, no pill buttons or badges, neutral sample portraits; what keeps a fixed colour
---

## What did 2.1.2 change?
- Its fonts and heading tokens (Playfair Display, DM Sans, weights, tracking) are declared only under `[data-pg-look="elegant"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). `pht-brand`, `pht-display` and `pht-quote` read the token, so they take the worn look's heading font.
- Buttons lost `rounded-pill`: every call, the room filter chips, the `$submit` default, Edit, the comment form's Send, the AI summary's two, the gift cards' Add to cart. Badges lost it too: room type and view, treatment lengths, offers, step numbers, booking and enquiry statuses, comment badges, Staff and Staff only. The look's `--pg-radius-*` gives the corner.
- Sample portraits (`$portrait`, parts.php) went from the Cocoa palette's brown `f5ebe0/5c3d2e` to the neutral `f1f5f9/334155`, as Marketplace's: under another palette they stood out.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`), the comment status (`text-danger-emphasis`) and the sent and new account notices (`alert-success`, `alert-info`) say a status.
- The e-mail pages keep their inline colours: a mail client reads no theme.

Related: docs/memory/designer/design-template-hotel.md, docs/memory/designer/design-template-look-wins.md, docs/memory/designer/design-template-theme-colours.md
