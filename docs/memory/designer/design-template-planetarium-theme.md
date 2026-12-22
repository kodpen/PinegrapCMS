---
name: design-template-planetarium-theme
description: Planetarium template 1.1.1: its fonts only under its own look (minimal) and with no look, no pill buttons or badges, the "seen with" badges on the palette; what keeps a fixed colour
---

## What did 1.1.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Sora, `--pg-font-body` IBM Plex Sans) are declared only under `[data-pg-look="minimal"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- No button or badge carries `rounded-pill`; the look's `--pg-radius-*` gives the corner.
- What a planet is seen with (`$seen_with`, `pages_public.php`) was told by `success` and `info`, the same in every palette. Now: naked eye `bg-secondary-subtle text-secondary-emphasis`, binoculars `bg-body-secondary text-body-emphasis`, telescope `bg-primary-subtle text-primary-emphasis`; each keeps its icon and word.
- The sample portraits (`placehold.co`) are neutral (`f1f5f9/334155`), not indigo.
- The first audience button on the shows page is `lang('All Dome Shows')`: `All Shows` is Music's key and reads "all concerts" in Turkish.

## What keeps a fixed colour, and why?
- A telescope night's On, Called Off and Moved badges (`text-bg-success`, `text-bg-danger`, `text-bg-warning`) and "Telescopes open tonight" (`text-bg-success`) say a status.
- The rating stars (`text-warning`) and the comment status (`text-danger-emphasis`) do too. The e-mail pages keep their inline colours: a mail client reads no theme.

Related: docs/memory/designer/design-template-planetarium.md, docs/memory/designer/design-template-planetarium-refresh.md, docs/memory/designer/design-template-theme-colours.md
