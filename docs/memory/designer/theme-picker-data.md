---
name: theme-picker-data
description: Theme picker lists: which look is in which family chip (Soft, Sharp, Classic, Plain), which palette in which tone chip, the twelve ready pairs, a template's pairs, a pair's name
module: design_themes
---

## Who changes these lists?
- Architect (2026-12-06): the families, the tones and the twelve ready pairs are the architect's to change; the catalogue code follows them ([[theme-picker-catalogue]]).

## Which look is in which family?
- The key `family` on each row of `pg_design_looks()`; the chips in this order, "All" first.
- `soft` ("Soft"): modern-soft, organic, pill, playful, layered, glass, display.
- `sharp` ("Sharp"): modern-sharp, technical, precision, bold.
- `serif` ("Classic"): elegant, editorial, luxe, paper.
- `plain` ("Plain"): minimal, corporate, and "No theme" (plain Bootstrap, the empty key), last.
- A look made in the editor (`file-<id>`) sits under a fifth chip "Yours", shown only when there is one.

## Which palette is in which tone?
- The key `tone` on each row of `pg_design_palettes()`; the chips in this order, "All" first.
- `warm` ("Warm"): terracotta, clay-sky, sunset, amber, cocoa, crimson, rosewood, berry, coral, burgundy.
- `nature` ("Nature"): olive, pine, emerald, forest, sage.
- `cool` ("Cool"): deep-teal, nordic, royal, classic, ocean, midnight, sky, aurora, cobalt, steel, electric, and "Bootstrap" (no palette, the empty key), last.
- `purple` ("Purple"): plum, lavender, fuchsia.
- `neutral` ("Neutral"): ink-sand, warm-mono, graphite, onyx, silver.
- A palette made in the editor (`file-<id>`) sits under a sixth chip "Yours", shown only when there is one.
- Inside a family or a tone the cards keep the catalogue's order. A test fails on a look without a family and a palette without a tone, so a new one cannot be added without its place.

## Which are the twelve ready pairs?
- `pg_design_theme_pairs()`, look then palette, in this order; the first six show in the row, "Show all 12" opens the rest.
- modern-soft + classic; organic + pine; display + onyx; luxe + plum; bold + amber; minimal + nordic.
- elegant + terracotta; editorial + ink-sand; technical + graphite; playful + coral; corporate + steel; glass + aurora.
- No look and no palette twice. A pair a template already leads with is left out of the row for that template.

## Which are a template's pairs?
- From `pg_design_template_suggestions()` (up to two looks, up to three palettes): the first look with each palette, then the second look with each palette. Restaurant: elegant with terracotta, olive, burgundy; then paper with the same three.
- The first pair is the one the template wears (`pg_design_template_theme()`), so nothing changes in what Publish, the installer or a preview address starts from.
- A narrow place (the installer's column, the drawer's first rows) shows the first four.
- A template with a single look and palette (hello-pinegrap, a template made from a design) has one pair; a design without a template has none: both start at "Other ready themes".

## How is a pair named?
- The palette's name, a middle dot, the look's name: "Terracotta · Elegant". On a card the palette's name is the strong word, the look's the quiet one.
- A pair worn that is in neither list (chosen one by one) is named the same way and shown as the head's line; no card carries the ring among the ready themes.
