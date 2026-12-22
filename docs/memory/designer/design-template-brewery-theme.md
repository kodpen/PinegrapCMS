---
name: design-template-brewery-theme
description: Brewery template theme: its fonts only under organic and with no look, no pill corner on a button or badge, the beer availability badges from the palette; what keeps a fixed colour
---

## What did 2.1.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Zilla Slab, `--pg-font-body` Work Sans, weights, tracking) are declared only under `[data-pg-look="organic"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- `rounded-pill` left 68 places. Buttons, the shared `$submit` and `$shop_button` calls included; badges: release notes, availability, season, step numbers, booking statuses, comment and staff badges. The look's `--pg-radius-*` gives every corner; the template left the look-wins test's pending list.
- A beer's availability (`$availabilities`, `parts.php`) was told apart by `text-bg-success` and `text-bg-warning`, the same in every palette, though it says no status: Brewed all year `text-bg-primary`, Seasonal beer `bg-primary-subtle text-primary-emphasis`, Limited release `bg-body text-body-emphasis border`, Taproom only `text-bg-secondary`.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.
- The e-mail pages keep their inline colours and 6 px button: a mail client reads no theme.

## Why has the event list's day column a least width?
- `pbw-date-col` (6.5em from 768 px): each row sized its own day column, so the event names started at a different place in every row (2.2.1, PR #17768; `test_brewery_assembly_event_days_share_a_column`).

Related: docs/memory/designer/design-template-brewery.md, docs/memory/designer/design-template-theme-colours.md
