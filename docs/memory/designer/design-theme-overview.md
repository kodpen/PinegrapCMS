---
name: design-theme-overview
description: Start file of a visual design's look and colour palette: which stylesheet holds what, their load order, what binds a change to a look, a palette or a dark page, which topic file to open
module: design_themes
---

## What is it?
- A visual design wears a look (fonts, corners, borders, shadows, control sizes) and a palette (its colours), both chosen in the Theme pane. Values, columns and load order: `design-theme-look-and-palette.md`. The picker itself: `theme-picker.md`.

## Which file holds what?
- Under `assets/css/themes/`, in load order: `bridge.css` (Bootstrap parts read the palette), `base.css` (Bootstrap parts read the look's `--pg-*` tokens), `looks/<key>.css`, `palettes/<key>.css`, then the design's own variables file.
- `includes/fn/design_themes.php`: the lists of looks and palettes, the palette generator, custom looks. The shipped palette files are built with `php tools/build_theme_palettes.php`, never edited by hand.

## What binds a change?
- Light mode of a running site does not change for a dark-mode fix (`design-theme-dark-filled-parts.md`).
- A dark rule has its light counterpart, so a light section inside a dark page keeps the light values.
- `pg_design_look_tokens()` keeps the last value of a token in a look file: the light values stand last (`design-theme-dark-card-edge.md`).

## Which file answers what?
- Dark page: lines, readable text, danger red `design-theme-dark-lines.md`; filled buttons, badges, checks `design-theme-dark-filled-parts.md`; cards, lists, menus without a border `design-theme-dark-card-edge.md`.
- Light page: a colour too pale for white `design-theme-pale-colours.md`; paper and accent `design-theme-paper-accent.md`.
- Looks: corners of tall fields `design-theme-field-corner.md`; the small drawing `design-theme-look-drawing.md`; Display, Precision and their palettes `design-theme-product-looks.md`; the drawn values of Pill, Layered, Paper and twelve palettes `design-theme-new-palettes-drawing.md`.
- Which look and palette a template suggests: `design-template-theme-suggestions.md`.

## How is a look or a palette added?
- A look: its file, its row in `pg_design_looks()` with the `preview` values. With a card border of 0 it also needs the dark ring. A palette: its row in `pg_design_palettes()`, then the build tool.
- Tests: `tests/design_themes_catalog_test.php`, `tests/design_theme_paper_accent_test.php`, `tests/dark_card_edge_test.php`.
