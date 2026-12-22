---
name: design-template-filmstudio-theme
description: Film Studio template theme: its fonts only under bold and with no look, no pill corner on a button or badge; what keeps a fixed colour
---

## What did 2.0.4 change?
- Its fonts and heading tokens (`--pg-font-heading` Oswald, `--pg-font-body` Inter, weights, tracking) are declared only under `[data-pg-look="bold"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- Buttons lost `rounded-pill`: the projects' filter buttons (All and each value), the comment form's Send and its small action buttons, the edit link, the AI summary's two. Badges lost it too: the film length chips, step numbers, industry and status of a project, enquiry statuses, the comment and staff badges.
- The look's `--pg-radius-*` gives every corner; the template left the look-wins test's pending list. Its colours already followed the palette.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.
- The e-mail pages keep their inline colours and 6 px button: a mail client reads no theme.

## Why is the Commercials icon `bi-tv`?
- `bi-badge-tv` is not in the shipped icon font, so the card had an empty place where its neighbours have an icon (2.1.1, PR #17768). `test_filmstudio_assembly_icons_are_in_the_font` compares every icon name of the template with the font's stylesheet.

Related: docs/memory/designer/design-template-filmstudio.md, docs/memory/designer/design-template-theme-colours.md
