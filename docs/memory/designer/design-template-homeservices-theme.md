---
name: design-template-homeservices-theme
description: Home Services template 2.1.1: its fonts only under modern-sharp and with no look, no pill corner on a badge, the check icons on the palette; what keeps a fixed colour
---

## What did 2.1.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Manrope, `--pg-font-body` Source Sans 3, weights, tracking) are declared only under `[data-pg-look="modern-sharp"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- Badges lost `rounded-pill` (12 places): the hero tag, the area chips, the opening hours' days, step numbers, visit and estimate statuses, the comment and staff badges. It had no pill button. The look's `--pg-radius-*` gives every corner; the template left the look-wins test's pending list.
- The check icons of the "What is included" lists (`$tick`, `pages_public.php`) were `text-success`, the same green under every palette: now `text-primary`.

## What keeps a fixed colour, and why?
- The emergency parts say an emergency: the red call icon and round call button (`text-bg-danger`), the `text-danger-emphasis` eyebrow and icons, the gas warning box (`bg-warning-subtle text-warning-emphasis`), always with the words.
- The rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`).
- The e-mail pages keep their inline colours and 6 px button: a mail client reads no theme.

Related: docs/memory/designer/design-template-homeservices.md, docs/memory/designer/design-template-theme-colours.md
