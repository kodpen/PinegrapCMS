---
name: design-template-gym-theme
description: Gym template 1.2.1: its fonts only under its own look (bold) and with no look, no pill buttons or badges; what keeps a fixed colour
---

## What did 1.2.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Oswald, `--pg-font-body` Inter, weights, tracking) are declared only under `[data-pg-look="bold"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). `pgy-display` and `pgy-brand` keep their uppercase and read the token, so they take the worn look's heading font.
- Buttons lost `rounded-pill`: the `$submit` default, Edit, the comment form's Send, the AI summary's two. Badges lost it too: class booking statuses, the opening hours badge on the home hero, the step numbers, the comment badges, Staff and Staff only (14 places). The look's `--pg-radius-*` gives the corner; it left the look-wins test's pending list.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`) and the comment status (`text-danger-emphasis`) say a status.
- The e-mail pages keep their inline colours: a mail client reads no theme.

Related: docs/memory/designer/design-template-gym.md, docs/memory/designer/design-template-look-wins.md, docs/memory/designer/design-template-theme-colours.md
