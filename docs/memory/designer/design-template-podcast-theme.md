---
name: design-template-podcast-theme
description: Podcast Network template 2.1.1: its fonts only under its own look (bold) and with no look, no pill buttons or badges, neutral sample portraits; what keeps a fixed colour
---

## What did 2.1.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Space Grotesk, `--pg-font-body` DM Sans) are declared only under `[data-pg-look="bold"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- No button or badge carries `rounded-pill`, the supporter tiers' buy buttons included; the look's `--pg-radius-*` gives the corner.
- The sample portraits (`placehold.co`) are neutral (`f1f5f9/334155`), not orange: a picture's address cannot follow the palette.

## What keeps a fixed colour, and why?
- The e-mail pages keep their inline colours: a mail client reads no theme.
- The rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.

Related: docs/memory/designer/design-template-podcast.md, docs/memory/designer/design-template-podcast-pages.md, docs/memory/designer/design-template-theme-colours.md
