---
name: theme-picker
description: Theme picker overview: ready themes (look + colour palette) in the installer, the New design window and the designer's "Theme" drawer; decisions, files
module: design_themes
---

## What is it?
- One picker that chooses a design's look and colour palette together, in three places: the installer's Design step, the New design window's Template tab, and the Page Design Studio's "Theme" drawer (opened from the top bar, Settings › Theme's "Change" and the Themes tab's head row).
- Ready themes come first ("Made for this template", then "Other ready themes" with "Show all 12"); under them the fold "Choose the look and the colours one by one" with the looks in families and the palettes in tones with a search box.
- Built by plan theme-picker, TP1-TP7 (#13972, #14014, #14054, #14053, #14088, #14124 and the close-out).

## Which decisions bind it?
- Owner (2026-12-06): one picker in the three places, ready themes first, each card a small page in the real look and palette, a Light | Dark switch; in the designer a drawer at the right, the canvas in sight. Record: `workflow/decisions-made-product-177.md`; the drawing he answered: [[theme-picker-drawing]].
- Architect (2026-12-06): one script draws it everywhere from one catalogue, no PHP twin; the installer keeps its two posted fields so a post without the script still carries the template's own pair; the switch redraws the cards only, never the design's colour mode.
- What a design stores is unchanged (`style.style_look`, `style.style_palette`); no schema change.

## What stayed as it was?
- The installer's posted fields `design_template_look` / `design_template_palette`; "Use This Template"'s `look` and `palette` on its address; the editor's `sd-style-look` / `sd-style-palette` inputs, `_sdThemeChoose()` and `_sdThemeApply()`.
- Colour mode, Page transition, Variables and Theme file in Settings › Theme; the look's small drawing in the Themes tab's head row ([[design-theme-look-drawing]]).
- The old pickers are gone: the installer's look chips and palette dots (TP3), the New design window's box (TP4), Settings › Theme's look and palette cards (TP6); the close-out removed the PHP look drawing (`pg_design_look_drawing()`) and the editor's unused suggestion lists.

## Which file holds what?
- The lists (families, tones, the twelve ready pairs, a template's pairs, how a pair is named): [[theme-picker-data]].
- The catalogue the picker reads (`pg_design_theme_catalog()`, `sdDesign.themes`): [[theme-picker-catalogue]].
- The script and stylesheet (`PGThemePicker.mount()`, options, events, keys, a card's small page, the pattern "Theme picker" on Design examples): [[theme-picker-script]].
- The installer's Design step ("Theme", four cards, "All themes"): [[theme-picker-install]]; the step around it: `platform/install-design-step.md`.
- The New design window's "Theme" row and "Change": [[theme-picker-new-design]].
- The designer's drawer ("Theme" button, "Undo", "Done"): [[theme-picker-designer-drawer]].
- Settings › Theme's "Theme" row, the Themes tab's head row, "Make your own look" and "Your own colours" inside the drawer: [[theme-picker-settings-row]].

## How is a new look or palette added?
- With its `family` or `tone` in the catalogue, else `tests/design_theme_picker_catalogue_test.php` fails; its place in the chips is in [[theme-picker-data]]. A new ready pair keeps "no look and no palette twice".

## How is a new place given the picker?
- Load the bundles `pg_theme_picker.min.css` / `.min.js` (`pg_css_bundle_tags()`, `pg_js_bundle_tags()`, or `_sdThemePickerLoad()` in the editor), hand the catalogue and the texts of `pg_design_theme_picker_texts()`, and set the host's fields on `pg-theme-picker-pick`; the picker writes nothing itself.
