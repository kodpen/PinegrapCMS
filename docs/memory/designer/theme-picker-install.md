---
name: theme-picker-install
description: The installer's Design step wears the theme picker: "Theme" with the pair's name, four ready-theme cards (cardsOnly), "All themes" opening the whole picker in a dialog; what it posts is unchanged
module: install_first_day
---

## What does the chosen template's block show for the theme?
- Under the description and "What this template has": the head line "Theme" with the worn pair's name ("Terracotta · Elegant"), four ready-theme cards two a row, the quiet button "All themes" (`bi-grid`) across the column, then "You can change both later in the editor, under Settings, Design, Theme." (TP3, #14054). The look chips and palette dots are gone.
- Drawn by `pg_install_ui_design_chosen($fields, $data)` in `includes/install/design.php`; the cards by `PGThemePicker.mount()` at `column` with `head: false`, `templateLimit: 4` and `cardsOnly: true` (no group line, no other ready themes, no fold).

## Which four cards?
- `pg_install_ui_design_pairs($look, $palette, $template_pairs, $ready_pairs)`: the template's own pair first (what picking it wears), then its pairs (`pg_design_template_pairs()`), then the ready pairs (`pg_design_theme_pairs()`) until four; no pair twice. A tile carries them as `data-cards`; its real pairs as `data-pairs` for the dialog's "Made for this template".

## What does a press do?
- A card sets the hidden fields `design_template_look` and `design_template_palette` and redraws the home page picture and the tour link (`pg_install_theme_wear()` in the page's script). Picking another template wears its own pair (`data-look`, `data-palette`) as before and redraws the cards with its four.
- "All themes" builds a `pgUI` dialog (`#pg_design_theme_dialog`, size xl, title "Theme", foot "Done" filled) with the picker at `wide`, fold closed, `head: false`. A pick is worn at once behind it; the four cards follow. Closing it destroys the picker and gives the focus back to "All themes".
- A card too narrow for both names (two a row on a phone) puts the look's name under the palette's (`.pgtp-grid-tpl .pgtp-name` wraps, #14240).
- The cards follow the panel's colour mode (`data-bs-theme`, else the system's).

## Where does the data come from?
- `pg_design_theme_builtin_catalog()` and `pg_design_theme_picker_texts()`, printed once as `<script type="application/json" id="pg_design_theme_data">`: no database is read, no look or palette of one's own is offered. The page prints `pg_theme_picker.min.css` and `.min.js` with the bundle helpers.
- The post is unchanged: the server still checks both values against the built-in looks and palettes ('' is "No theme" and "Bootstrap").

## Why cardsOnly and not a rule in the installer's stylesheet?
- Panel CSS is in `@layer custom`; the picker's stylesheet is unlayered, so its `display: grid` beat a layered `display: none` and all ten cards and the fold showed. The option keeps the markup out instead.

Tests: `tests/installer_design_step_test.php` (markup, the four pairs), `tests/theme_picker_js_test.php` (`cardsOnly`).

Related: docs/memory/platform/install-design-step.md, docs/memory/designer/theme-picker-script.md
