---
name: design-theme-dark-filled-parts
description: How a part filled with a dark brand colour is told apart on a dark page: button, badge, checkbox, switch, page number, progress bar, active row drawn with --pg-<role>-edge (#17414, #17439)
module: design_themes
---

## How is a filled button seen on a dark page (#17414)?
- Its fill stays the brand colour: Ink & Sand's #1f2933 is 1.05:1 on the dark body; another fill would repaint running sites.
- Its border, 1 px as before, takes the line colour (Ink & Sand 3.81:1) through `--pg-<role>-edge`: `.btn-primary`, `.btn-secondary` and the filled hover and active state of `.btn-outline-*`. A palette without a line (Amber's primary) draws as before.
- `bridge.css` sets the edge to the line under `[data-bs-theme=dark]` and to `initial` under `[data-bs-theme=light]`: the fill's colour again.
- Architect (2026-12-21): light mode never changes. The line itself would put a grey border on the two pale colours' buttons (`design-theme-pale-colours.md`).

## How are the other filled parts seen there (#17439)?
- Same edge, dark page only, no size changed. On the border: checked checkbox, radio, switch and dash, active page number, active list row.
- Without a border, an inner 1 px ring (`box-shadow: inset 0 0 0 1px var(--pg-<role>-edge)`): badge (not on a `bg-opacity-*` fill), progress bar, active pill tab, active menu item, a flush list's active row, and the page number in a look that gives it no border (Pill, Elegant).
- The ring has no fallback on purpose: without an edge the declaration is void, so no shadow on a light page or under Amber's primary. `:where()` keeps it weak: a focus halo or a design's own shadow wins.

## What was left as it is?
- `.text-bg-primary` on anything but a badge (a card, a band) gets no edge.
- `--bs-<role>-bg-subtle` is darker than the dark body for 67 of the 68 built-in colours (Ink & Sand #06080a): alerts and `.bg-primary-subtle` read as a hole.
- Pill and Layered cards have no border, and their shadow is 1 to 3 of 255 levels on the dark body: no edge there.

## What guards it?
- `tests/design_themes_catalog_test.php`: the fill stays the brand colour, each border and ring of `bridge.css` reads the edge, and no ring has a fallback.

Related: docs/memory/designer/design-theme-dark-lines.md, docs/memory/designer/design-theme-pale-colours.md
