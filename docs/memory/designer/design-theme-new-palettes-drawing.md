---
name: design-theme-new-palettes-drawing
description: The drawing of plan template-refresh's TF3: twelve palettes of four colours (primary, secondary, paper, accent) and three looks (Pill, Layered, Paper), with their values
---

## Where is the drawing?
- `designer/design-theme-new-palettes-drawing/` (removed once built; in git at `592ad1f18a`): `palettes.html` with `palettes.jpg`. The sheet draws itself from the lists in its script; `?lang=tr` gives Turkish labels.
- Part A shows six of today's palettes on white, B the twelve new ones (numbers 1 to 12), C the three new looks (13 to 15), and a table under them says what changes, line by line.
- The owner chose it as drawn, and the 22 palettes of today stay untouched under the new ones (2026-12-04, agent channel polls 13 and 14, `workflow/decisions-made-product-156.md`). He saw it in Turkish; the steps write the English names.
- Built by TF3, the palettes and looks (`design-theme-paper-accent.md`), and TF5, a template's lists (`design-template-theme-suggestions.md`).

## What is new in a palette?
- Today a palette is `primary` and `secondary` and the page stays white (`design-template-theme-colours.md`).
- A palette may carry two more colours, both optional: `paper`, a pale tint for the page and its soft surfaces, and `accent`, for small parts only (a badge, a mark, a highlight).
- Cards stay white on the paper. In a dark design the paper is not used.
- Text on the accent is dark or white, whichever reads better (the sheet's `on()`); the accent is never a button's or a link's colour.
- A palette without the two keys writes the stylesheet it writes today: the 22 palettes and every custom palette are unchanged.
- The Theme pane and Choose a Template list the twelve first, the 22 under them.

## Which palettes? (key: primary, secondary, paper, accent)
- `terracotta`: #a8492a, #2f3e46, #fbf6f0, #e9c46a. `olive`: #5a6b2f, #3a2e25, #f8f6ec, #d9a441.
- `ink-sand`: #1f2933, #946026, #f7f3ea, #d1495b. `deep-teal`: #0b5563, #a84a1a, #f1f8f8, #f4b942.
- `plum`: #6d2e5b, #2d3047, #faf5f8, #e0a458. `nordic`: #2e4a62, #4f6f66, #f3f7f9, #e07a5f.
- `rosewood`: #a23b4a, #3d405b, #fdf6f4, #81b29a. `pine`: #1f5c4a, #23302b, #f2f8f4, #e9b44c.
- `royal`: #3a3fa8, #111827, #f5f6fd, #f2a65a. `clay-sky`: #96553a, #2f6690, #faf6f2, #86bbd8.
- `warm-mono`: #262220, #7a6f66, #f8f5f1, #c8553d. `berry`: #b0224f, #1b3a4b, #fdf5f7, #f6ae2d.
- Names on the sheet: Terracotta, Olive Grove, Ink and Sand, Deep Teal, Plum, Nordic, Rosewood, Pine, Royal, Clay and Sky, Warm Mono, Berry.
- Checked: white on every primary is 5.7:1 or more, every secondary on its paper 4.5:1 or more, the sheet's dark text on every paper 15:1 or more. No colour is pale (`design-theme-pale-colours.md`).

## Which looks?
- `pill` (13): fully rounded buttons and fields, 22 px cards, one soft wide shadow (`0 6px 18px` at 8%), no lines, headings 700.
- `layered` (14): 18 px cards on a two-step shadow (`0 1px 2px` at 8% and `0 12px 32px` at 14%), 14 px buttons, headings 800.
- `paper` (15): flat, 1.5 px lines in place of shadows, 10 px cards, 8 px buttons, serif headings at 600.
- Each gets its `preview` row for the small drawing (`design-theme-look-drawing.md`).

## What does a template suggest?
- Today one look and one palette. New: up to three palettes and two looks that fit its trade; the first pair is worn at Publish, the others stand first in the Theme pane's lists.
- Which template suggests which: `design-template-theme-suggestions.md`, a new palette first, no two templates leading with the same pair.

Related: docs/memory/designer/design-template-refresh-rules.md, docs/memory/designer/design-theme-look-and-palette.md, docs/memory/designer/design-template-theme-colours.md
