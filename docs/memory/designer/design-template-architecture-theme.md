---
name: design-template-architecture-theme
description: Architecture template 2.1.1: its first look is modern-sharp, which gives the square corners; Jost only there and with no look; no rounded-0; the brand on a phone; what keeps a fixed colour
---

## Why is the first look `modern-sharp`?
- Square corners are the template's character. They came from `rounded-0` on buttons, badges, alerts and cards, which beat every look. The classes are gone and the look with square corners comes first; the second is `paper`.

## What else did 2.1.1 change?
- Its fonts and heading tokens (Jost, Karla) are declared only under `[data-pg-look="modern-sharp"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). A change of the first look changes this selector too.
- `.pai-display` reads `--pg-heading-weight` and `--pg-heading-tracking`.
- On a phone the spaced brand name pushed the menu button to a second line: the brand leaves room for it and a long name ends with an ellipsis.
- In the dark theme `.border-primary` (the rule beside a client's words) takes `--pg-primary-fg`: Ink & Sand, Graphite and Warm Mono are as dark as the page.

## What keeps a fixed colour, and why?
- The alerts, the rating stars and the comment status (`text-danger-emphasis`) say a status.
- The e-mail pages keep their inline colours and corners: a mail client reads no theme.

Related: docs/memory/designer/design-template-architecture.md, docs/memory/designer/design-template-theme-colours.md
