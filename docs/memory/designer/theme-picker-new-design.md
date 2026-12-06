---
name: theme-picker-new-design
description: The New design window's Template tab wears the theme picker (TP4, #14053): the "Theme" row, "Change", the first card "Each template in its own theme", what a pick redraws
module: design_themes
---

## What does the Template tab show above the template cards?
- One row (`pg_designer_template_theme_picker()` in `includes/designer_screen.php`): three overlapping dots of the worn palette, "Theme", a quiet line, at the right the quiet button "Change". It replaced the box of look chips and palette dots (TP4, #14053).
- The line is "each template in its own" at the start, else the pair's name: palette · look. A look or palette picked one by one while the other is still the template's own reads "the template's own palette" / "the template's own look".
- The dots: the palette's main and second colour, then its accent, its paper or white; Bootstrap's for "Bootstrap". For each template's own, the main colours of the first three ready themes (`pg_designer_template_theme_dots()`, twin `dots()` in the script).

## What does "Change" open?
- The theme picker (`PGThemePicker.mount()`, `theme-picker-script.md`) under the row, pushing the cards down; the button reads "Close" while it is open (`aria-expanded`). Drawn on the first opening; closed again it keeps its state.
- Options: `wide`, no `templatePairs` (no "Made for this template"), `head: false` (the row is the head), fold closed, `own: false`, `mode: light`. The group reads "Ready themes", not "Other ready themes".
- Its first card is the picker's `first` option (`{look, palette, name, icon}`, the icon in place of a small page, `PGThemePicker.pure.readyShown()`): "Each template in its own theme", the stars icon, `@template` for look and palette, worn at the start. It takes one of the six places: five ready themes beside it, "Show all 12" shows the rest.
- Under the picker the line "You can change both later in the editor, under Settings, Design, Theme."
- The catalogue is `pg_design_theme_builtin_catalog()` (no database): a look or palette of one's own is chosen in the editor's theme drawer ([[theme-picker-designer-drawer]]). The old box listed palettes from theme files too.

## What does a pick redraw?
- `pg-theme-picker-pick` sets the state and runs `sync()`, as the chips did: every card's `data-use` (`&look=&palette=`, `@template` resolved to the card's own, `theme()` twin of `pg_designer_template_card_theme()`), its "Preview" link and its picture's wanted address (`themed()` twin of `pg_designer_template_theme_query()`); 300 ms later `PGLivePicture.set()` redraws, cards in view first (`designer-home-pictures.md`). "Use this template" carries the pair.

## Where is it loaded and tested?
- The picker's bundles are printed with the gallery inside the New design window (`pg_css_bundle_tags()`, `pg_js_bundle_tags()`); the data is the JSON `#sd-tpl-theme-data`. Styles of the row: `assets/css/designer_home.css` (`.sd-tpl-theme*`).
- `tests/designer_home_test.php` (`test_designer_template_theme_row`), `tests/theme_picker_js_test.php` (`readyShown`).
