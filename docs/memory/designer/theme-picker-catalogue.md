---
name: theme-picker-catalogue
description: Theme picker catalogue (sdDesign.themes): look families, palette tones, the twelve ready pairs, a template's pairs, a palette's dark colours
module: design_themes
---

## What does the catalogue carry for the theme picker?
- `pg_design_theme_catalog()` (`includes/fn/design_themes.php`, the editor's `sdDesign.themes`) adds `pg_design_theme_picker_lists()`: `families` and `tones` (ordered `{key, name}` chips, names through `lang()`), `emptyPlaces`, `bootstrapDark`, `pairs`.
- Each look row has `family` (`soft`, `sharp`, `serif` shown "Classic", `plain`); each palette row has `tone` (`warm`, `nature`, `cool`, `purple`, `neutral`) and `dark`. The lists and orders are those of the plan's data file; `pg_design_look_families()` and `pg_design_palette_tones()` hold the chip order.
- "No theme" (look `''`) sits under `plain`, "Bootstrap" (palette `''`) under `cool`: `pg_design_theme_empty_places()`.

## How is a new look or palette added?
- With its `family` or `tone`: `tests/design_theme_picker_catalogue_test.php` fails on a row without a known one, and lists every family's and tone's members.
- A `tone` writes nothing into the palette's stylesheet; `php tools/build_theme_palettes.php --check` stays clean.

## Which are the ready pairs?
- `pg_design_theme_pairs()`: twelve `{look, palette}` in order, no look and no palette twice (the test checks both). Leaving out a pair a template leads with is the picker's job, not the list's.

## What are a palette's dark colours?
- `pg_design_palette_dark_colors($primary, $secondary, $paper, $accent)`: `primary`/`secondary` are the dark block's `--pg-primary-fg`/`--pg-secondary-fg`, `paper` is `#212529` (the dark block writes `var(--bs-body-bg)`), `accent` is unchanged; `''` where the palette has no paper or accent. Built-in and custom palette rows carry it as `dark`.

## What are a template's pairs?
- `pg_design_template_pairs($tpl)` (`includes/fn/designer.php`): the first suggested look with each suggested palette, then the second look with each (`pg_design_template_suggestions()`). Restaurant: elegant with terracotta, olive, burgundy, then paper with the same three.
- The first pair is the worn theme (`pg_design_template_theme()`); a template naming `''` for look or palette wears that, so it stands in. A single look and palette gives one pair; no template, or a look or palette left to the default (`null`), gives none.
- The request `designer/template_theme` answers `pairs` beside `palettes` and `looks`.
