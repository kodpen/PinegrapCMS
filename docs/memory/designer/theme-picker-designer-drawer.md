---
name: theme-picker-designer-drawer
description: The Page Design Studio's theme drawer (TP5): the top bar's "Theme" button, the drawer with the theme picker, a press worn on the canvas, "Undo" and "Done"
module: design_themes
---

## What does the top bar's "Theme" button open?
- `#sd-theme-btn` (`bi-palette2`, "Theme") stands before "Preview"; below 1,024 px only its icon shows. `_sdThemeDrawerSync()` hides it, and closes the drawer, for a design built without a framework (`_sdUsesBootstrap()` false) and a content-level operator (#15048: their save never writes the theme); it runs from `_sdThemeApply()`, so a framework change in the assets panel is followed.
- It opens `#sd-theme-drawer` (`pg_designer_theme_drawer()` in `includes/designer_screen.php`): 380 px at the right of `.sd-body`, over the right column, no backdrop; the canvas stays live. Built in TP5 (#14088).

## How is the drawer put together?
- The parts of "Drawer" on the Design examples screen: `drawer-header` with `drawer-title` "Theme", under it the worn pair's name (`PGThemePicker.pure.pairName()`, wrapping), the `pg-seg` "Light | Dark" (sun and moon), `btn-close`; `drawer-body` with the picker; `drawer-footer` with "Undo" (`pg-button-ghost`) and "Done" (`pg-button-fill`).
- It carries `sd-chrome-dialog` and `data-bs-theme="dark"`: the token block `:is(.dialog, .sd-theme-drawer).sd-chrome-dialog` in `style_designer.css` dresses Bootstrap and look A on the chrome's dark tokens. Its own rules: `assets/css/style_designer_theme_drawer.css` (listed in `style_designer.txt`), which also sets the picker's `--pgtp-*` frame colours.
- `z-index: 52`: above the right column's resize handle (20) and the bottom panel docked on a phone (51), under the docked sheet's backdrop (55). At 40 the phone's bottom strip covered "Undo" and "Done".

## What does the picker get?
- `_sdThemeDrawerMount()`: `PGThemePicker.mount()` on `#sd-theme-drawer-lists` (inside `#sd-theme-drawer-body`) with `width: 'drawer'`, `open: true` (the fold open), `head: false` (the drawer draws its head), `own: true` ("Yours" and the dashed tiles, [[theme-picker-settings-row]]), the catalogue `sdDesign.themes`, the texts by `_sdT()` (`_sdThemeDrawerTexts()`, the keys of `pg_design_theme_picker_texts()`).
- `templatePairs` are the `pairs` of the request `designer/template_theme`, kept by `_sdThemeSuggestions()` beside `looks` and `palettes`; the picker is updated when they arrive. A design without a template starts at "Other ready themes".
- The script and stylesheet load on the first opening through `_sdThemePickerLoad()` (`sdDesign.themes.picker`); a failure writes "The themes could not be loaded. Try again." in the body and a "Try again" button that loads again (#15048).

## What does a press do?
- `pg-theme-picker-pick` runs `_sdThemeWear(look, palette)`: both hidden inputs (`sd-style-look`, `sd-style-palette`), a builder's try cleared, `_sdThemeApply()` once on the canvas, the Theme pane redrawn, `pg-design-theme-change`. The next Save or Publish keeps the pair (the inputs are in `_pgStyleJSON()`); nothing is saved by the drawer itself.
- A change made in Settings › Theme while the drawer is open moves the picker's ring through the same event.

## What do "Undo", "Done" and the switch do?
- "Undo" drops an open builder and wears the pair worn when the drawer opened; it is disabled until the worn pair differs from it. Both are set only on an opening from closed (#14240). "Done", the close button and Escape only close the drawer.
- "Light | Dark" redraws the cards only (`picker.mode()`), never the canvas; each opening starts from the design's colour mode (`_sdColorModeDark()`).

## What opens it besides the button?
- Settings › Theme's "Change" and the Themes tab's head row, through `_sdThemeDrawerFromSettings()`; the dashed tiles open their builder inside it: [[theme-picker-settings-row]].

## Where is it tested?
- `tests/designer_theme_drawer_test.php`: the markup, the button before "Preview", the stylesheet in the bundle list, the mount options and the pick wiring.
