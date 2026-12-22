---
name: design-theme-overview
description: Start here for a design's look and colour palette: which file holds the stylesheets, the generator, dark mode's lines, fills and subtle backgrounds, pale colours, paper and accent
module: design_themes
---

## What is it?
- A visual design wears a look (corners, shadows, type) and a colour palette, each a stylesheet of its own: values, load order on site, canvas and preview in [[design-theme-look-and-palette]]. They are chosen in the picker ([[theme-picker]]).

## Which file holds what?
- `includes/fn/design_themes.php`: the lists, and the generator `pg_design_palette_css()`; `_pg_theme_role()` writes every variable of one colour, a light and a dark block.
- `assets/css/themes/palettes/*.css`: built by `php tools/build_theme_palettes.php`, never edited by hand. `looks/*.css`: written by hand. `bridge.css`: Bootstrap's parts reading the palette's variables; `base.css`: the parts reading the look's.

## Which decisions bind it?
- Architect (2026-12-21): a change for dark mode never changes light mode; a light section inside a dark page takes the light values back ([[design-theme-dark-filled-parts]]).
- A filled part keeps the brand colour in both modes; on a dark page its edge is drawn, not another fill.

## Where is each part of the colours?
- Dark mode's outlines, focus ring and readable text shade, danger text: [[design-theme-dark-lines]].
- Dark mode's subtle backgrounds (alert, soft band, table row) and the texts on them: [[design-theme-dark-subtle]].
- Light mode's links and coloured text on their own soft band or alert: [[design-theme-light-soft-band]].
- Dark mode's filled parts (button, badge, checkbox, page number): [[design-theme-dark-filled-parts]].
- A colour too pale for a white page: [[design-theme-pale-colours]]. The optional paper and accent: [[design-theme-paper-accent]].

## Where are the looks?
- The looks and palettes for product pages: [[design-theme-product-looks]]; the twelve palettes and three looks of the drawing: [[design-theme-new-palettes-drawing]].
- A tall field's corner: [[design-theme-field-corner]]. The small drawing of a look in the editor: [[design-theme-look-drawing]].

## How is a colour rule changed?
- Change `_pg_theme_role()`, rebuild the palettes, and hold the contrast over all 68 colours in `tests/design_themes_catalog_test.php`. A palette made in the editor follows when it is saved again.
