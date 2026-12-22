---
name: design-template-gallery-theme
description: Art Gallery template 1.3.1: its first look is Precision (square corners), fonts and weights only under it, boxes and controls take the look's corner, pictures stay square
---

## Why is its first look Precision?
- The template's character is the square corner. It was forced with `rounded-0` on 77 buttons and badges under Minimal, whose corner is 6 px, so no look could change it. The classes are gone, and `looks` leads with `precision` (flat, square, hairlines, spaced capitals on buttons), then `paper` ([[design-template-theme-suggestions]]). Terracotta with Precision is a pair no other template leads with.

## What else did 1.3.1 change?
- Its fonts and heading tokens stand only under `[data-pg-look="precision"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants ([[design-template-look-wins]]); so do the weights and tracking drawn for them (`h1` to `h6`, `pgl-display`, `pgl-brand`). A title carries no `fw-bold` / `fw-semibold`: any other look gives its own weight.
- Inter also loads 700 and 800: Pill, Layered and Paper set their titles in it or use its bold, and with 600 as the heaviest the hero lost its weight.
- Cards, form boxes, side panels, notes, the search field and the account menu lost `rounded-0`, and the bare boxes gained `rounded`: the look's corner, 0 under Precision.
- Pictures, works and the invitation card stay square in every look: they are works on a wall. The cards that hold only a picture and its label carry `shadow-none`: Pill and Layered drew a shadow round the bare text.
- The viewing band's columns are 7 and 5, so its two buttons stand side by side.
- Notes were `alert-secondary`, a dirty grey slab where the second colour is near black: now `alert bg-body-tertiary border`. The breadcrumb's Homepage link is `link-body-emphasis`, not the second hue.
- The e-mail button keeps its square corner in its inline style, not by a class.

## What keeps a fixed colour, and why?
- Rating stars (`text-warning`, with the rating in words), the comment status, the Sent and New Account alerts, the state dots of a work (Available, Reserved, Sold), and the e-mail pages' inline colours: a status, or a mail client that reads no theme.

## What was opened?
- Sandbox, every page but the e-mails drawn from the template file with the site's stylesheets and `data-pg-look` set, in terracotta, warm-mono, graphite x precision, paper, pill and no look x light, dark at 1440 px (1st palette, light, at 390 px), scanned with `pg_contrast.js` for contrast and for sideways scroll: clean. Read by eye: every public page in two looks, home and inner pages at 390 px.
- Seen and left: a solid primary button nearly vanishes on a dark page in Warm Mono and Graphite. That is the palette's file, as Ink and Sand's (#17414).

## Which tests cover it?
- `tests/design_template_look_type_test.php` (weights, cards, titles, notes) and `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-gallery.md, docs/memory/designer/design-template-look-wins.md
