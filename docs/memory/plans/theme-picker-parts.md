---
name: theme-picker-parts
description: Plan theme-picker's build: one script and one stylesheet drawing the picker from one catalogue in the installer, the New design window and the designer; what each host hands and gets
---

## Why one script?
- Architect (2026-12-06, agent channel message 816): the three places drew the same choice three ways because each had its own code (PHP radios in the installer and the New design window, the editor's cards in Settings › Theme). One script draws the picker everywhere; there is no PHP twin to keep in step.
- The installer needs a script anyway to install a template. Its two posted fields stay in the form with the template's own pair as their value, so the step still posts a theme when the script did not run.

## What is the catalogue? (TP1)
- `pg_design_theme_catalog()` (`includes/fn/design_themes.php`) is what the editor gets as `sdDesign.themes` today. TP1 adds to it: each look's `family`, each palette's `tone`, the families and tones with their labels in order, the ready pairs, and for a card drawn dark the palette's dark colours as its stylesheet writes them.
- A template's pairs come from a function beside `pg_design_template_suggestions()`; the request `designer/template_theme` answers them too, so the editor asks once per template as today.
- The lists themselves: [[theme-picker-data]]. `php tools/build_theme_palettes.php --check` must stay clean: a `tone` writes nothing into a palette's stylesheet.

## What is the script? (TP2)
- `assets/js/pg_theme_picker.js`, `window.PGThemePicker`, a bundle of its own in `pg_js_bundles()` (`core/js-bundles.md`); it uses no jQuery and nothing of the panel or the editor, since the installer loads neither.
- `PGThemePicker.mount(host, options)`: the catalogue, the template's pairs, the worn look and palette, the width kind (`wide`, `column`, `drawer`), whether the fold starts open, whether "Yours" and the two dashed tiles show, the texts (already translated by the host: `lang()` on the PHP pages, `_sdT()` in the editor).
- It answers by events on the host: a pick (look, palette, whether a ready theme or one list), a press on a dashed tile. It writes nothing itself: the host sets its fields and redraws its page.
- A card's small page is HTML drawn from the look's `preview` row and the palette's four colours, as `_sdThemeLookDemo()` does today for one look; that function's drawing moves into the script and the editor calls it from there.
- Its stylesheet is one file loaded by the three hosts. Surface, line, text and accent come from custom properties each host sets, so it sits right in the installer's light frame, the panel's dialog and the editor's dark chrome.
- Keys: the card groups are radio groups (arrows move, Space picks), the chips a tab list, the fold a button with `aria-expanded`; the worn card carries `aria-checked`. Tests run the script under Node for the order of pairs, the filters and the search.

## How does each host load it?
- The installer and the New design window print the bundle with `pg_js_bundle_tags()`.
- The editor loads it on the first opening of the drawer, as a part of its own (`designer/designer-parts-on-demand.md`); a source sits in one bundle only (`tests/js_bundles_test.php`), so the part's own file is its glue and the shared bundle's address is handed in `sdDesign`.

## What stays as it is?
- The installer's fields `design_template_look` and `design_template_palette`; the New design window's `look` and `palette` on the address of "Use This Template"; the editor's `sd-style-look` and `sd-style-palette` inputs, `_sdThemeChoose()` and `_sdThemeApply()`.
- The small 48×32 look drawing (`designer/design-theme-look-drawing.md`) stays where it is used outside the pickers (the Themes tab's head row).
- Colour mode, Page transition, Variables and Theme file in Settings › Theme.
