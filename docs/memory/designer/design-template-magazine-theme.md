---
name: design-template-magazine-theme
description: Magazine template 1.4.1: its fonts (Fraunces, Iowan Old Style, DM Sans) only under its own look (editorial) and with no look, no pill buttons or badges
---

## What did 1.4.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Fraunces, `--pg-font-body`, weights, tracking) and its own faces `--pm-text` (the system serif) and `--pm-sans` (DM Sans) are declared only under `[data-pg-look="editorial"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants ([[design-template-look-wins]]).
- Under any other look `--pm-text` and `--pm-sans` fall back to `var(--pg-font-body)` (the `:root,[data-bs-theme]` rule, which keeps `--pm-accent`): story text, labels, controls and meta lines take the worn look's body font.
- Buttons lost `rounded-pill`: Listen, Pause, Stop, the AI summary's two, the theme toggle, the section chips. The status badges lost it too (9 places). The look's `--pg-radius-*` gives the corner; it left the look-wins test's pending list.
- The story cards keep `rounded-0`: a card, not a button, badge or chip; the square edge is the editorial page.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`), the comment status and the Notify Me error (`text-danger-emphasis`) say a status.
- The e-mail pages and the e-mailed comment list keep their inline colours: a mail client reads no theme.

Related: docs/memory/designer/design-template-magazine.md, docs/memory/designer/design-template-look-wins.md, docs/memory/designer/design-template-theme-colours.md
