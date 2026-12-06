---
name: theme-picker-script
description: Theme picker script and stylesheet (pg_theme_picker.js, PGThemePicker.mount): options, events, keys, a card's small page, the host's colours, the pattern "Theme picker"
module: design_themes
---

## What is it?
- `assets/js/pg_theme_picker.js`, `window.PGThemePicker`, its own bundle `pg_theme_picker.min.js` (`includes/asset_lists/js/pg_theme_picker.txt`); its stylesheet `assets/css/pg_theme_picker.src.css`, bundle `pg_theme_picker.min.css`. No jQuery, nothing of the panel or the editor (`tests/theme_picker_js_test.php`). Built in TP2 of plan `plans/theme-picker.md` (#14014).

## What does a host hand to PGThemePicker.mount(host, options)?
- `catalog` (`pg_design_theme_catalog()`, or `pg_design_theme_builtin_catalog()` where no database is read), `templatePairs` (`pg_design_template_pairs()`), `look`, `palette`, `width` (`wide`, `column`, `drawer`), `open` (the fold), `own` ("Yours" chips and the dashed tiles), `head` (false: the host draws its own), `mode`, `templateLimit` (default 6 at `wide`, 4 elsewhere), `first` (`theme-picker-new-design.md`), `texts`.
- `cardsOnly` draws the template's cards alone: no group line, no other ready themes, no fold (the installer's block, `designer/theme-picker-install.md`).
- `texts` are translated by the host: `pg_design_theme_picker_texts()` for a PHP page, `_sdT()` in the editor. `{n}` in `showAll`, `{looks}` and `{palettes}` in `foldCount` are filled by the script.
- It returns `{element, set(look, palette), mode(m), update(options), destroy()}`.

## What does it answer?
- Events on the host, bubbling: `pg-theme-picker-pick` `{look, palette, kind}` (`theme` for a ready card, `look`, `palette`), `pg-theme-picker-new` `{kind}` for a dashed tile, `pg-theme-picker-mode` `{mode}`.
- It writes nothing of the host's: the host sets its fields and redraws its page. The picker moves its own ring at once.

## Which keys work?
- Each card group is a radio group: arrows (and Home, End) move the focus, Space or Enter wears; one card a group is in the Tab order, the worn one. Chips are a tab list (arrows choose). The fold is a button with `aria-expanded`. Escape in the search clears it.

## How are the lists ordered?
- `PGThemePicker.pure`: the template's pairs in their order, unknown keys and repeats left out; the other ready pairs in `pg_design_theme_pairs()` order less the ones the first group shows (Restaurant leaves out elegant + terracotta, 11 remain).
- Inside a family or tone the catalogue's order; "No theme" last of Plain, "Bootstrap" last of Cool, one's own only under "Yours". The search looks through every tone by name, case, accents and the Turkish i folded.

## What is a card's small page?
- `PGThemePicker.page(preview, colors, opts)`: a menu line, "Aa" in the look's type, two text lines, a filled and an outlined button in the look's button corner, a card in the look's corner, line and shadow with an accent square. `opts.aa` is a look card's large grey "Aa"; `opts.button` a label.
- Sizes are `cqi` of the page (the outer span is the size container), so it keeps its proportions at any card width. Dark cards take the palette's `dark` colours (`designer/theme-picker-catalogue.md`).
- The editor's look cards in Settings › Theme draw it: `_sdThemeLookDemo()` calls `PGThemePicker.page()`; `_sdThemePickerLoad()` appends `sdDesign.themes.picker` (the stylesheet and script addresses) on the pane's first drawing and draws it again.

## How does it take the host's colours?
- The host sets `--pgtp-surface`, `--pgtp-line`, `--pgtp-text`, `--pgtp-accent` on the picker's box or above it; each falls back to the panel token of its role (`--pg-surface-inset`, `--pg-border-color-translucent`, `--pg-fg-body`, `--pg-accent`), so the panel sets none.

## Where is it shown?
- Design examples, pattern "Theme picker" (`pg_look_examples_theme_picker_pattern()`), in both panes at `wide` (fold open), `column` (440 px, fold closed) and `drawer` (380 px, fold open, dashed tiles), with the Restaurant template's pairs; the dark pane draws the cards dark. The shared data is printed once by `pg_look_examples_theme_picker_data()`.
