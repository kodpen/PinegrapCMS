---
name: design-template-events-theme
description: Events template 2.1.1: its fonts only under its own look (modern-soft) and with no look, no pill buttons or badges, tracks on the palette; what keeps a fixed colour
---

## What did 2.1.1 change?
- Its fonts and heading tokens (`--pg-font-heading` Space Grotesk, `--pg-font-body` Inter, weights, tracking) are declared only under `[data-pg-look="modern-soft"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- Buttons lost `rounded-pill` (9 places): the staff and member boxes, Sign Up and Log out in the header, the comment and message forms' Send, the AI summary's two. Badges lost it too: event kinds, tracks, statuses, the topic list, the comment badges.
- The tracks were told apart by status colours (`success`, `warning`, `danger`), the same in every palette. Each track now carries its badge classes (`badge` in `$tracks`, `parts.php`), as Courses' subjects do: Product & Design `bg-primary-subtle text-primary-emphasis`, Engineering `bg-secondary-subtle text-secondary-emphasis`, Growth & Marketing `bg-body-secondary text-body-emphasis`, Leadership `bg-body text-body-emphasis border`.
- The look's `--pg-radius-*` gives every corner now; the template left the look-wins test's pending list.

## What keeps a fixed colour, and why?
- The e-mail pages keep their inline colours and 6 px button: a mail client reads no theme.
- The alerts, the rating stars (`text-warning`, with the rating in words) and the comment status (`text-danger-emphasis`) say a status.

Related: docs/memory/designer/design-template-events.md, docs/memory/designer/design-template-events-refresh.md, docs/memory/designer/design-template-theme-colours.md
