---
name: theme-picker-settings-row
description: Settings › Theme's "Theme" row that opens the theme drawer, the Themes tab's head row, and "Make your own look" / "Your own colours" opened inside the drawer (TP6)
module: design_themes
---

## What does Settings › Theme show?
- Tab "Look and colours" (`_sdThemeRender()`): one value row "Theme" (`.sd-th-row`): the worn palette's dots (main, second, accent; `_sdThemeDots()`), "Theme" over the pair's name (`_sdThemeDrawerName()`, drawn again once the picker's bundle has run), the quiet button "Change" (`data-th-act="drawer"`). Then "Colour mode" and "Page transition" as before. Built in TP6 (#14124).
- The look and palette cards are gone (`_sdThemeLookDemo()`, `_sdThemeGroup()`, the `data-th-look` / `data-th-pal` bindings and the `.sd-th-look*`, `.sd-th-pal*`, `.sd-th-sw*`, `.sd-th-new*` rules). The tab "Variables" and the section "Theme file" stay.

## What does "Change" do?
- `_sdThemeDrawerFromSettings()`: when Settings is open it is hidden first and the drawer opens on its `hidden` event, so the dialog's focus return does not take the drawer's; otherwise the drawer opens at once (`_sdThemeDrawerOpen()`).
- The Themes tab's head row (the look's small drawing) has the same button (`bi-palette2`, "Change the theme"): the kit hands `_sdThemeDrawerFromSettings` to `style_designer_theme.js` in place of `_sdOpenThemeSettings`.

## How do the builders open in the drawer?
- The drawer mounts the picker with `own: true` on `#sd-theme-drawer-lists`; "Yours" chips and the dashed tiles show. A tile sends `pg-theme-picker-new` (`kind` look or palette) and runs `_sdThemeAction('look-new' | 'pal-new')`.
- `_sdThemeBuilderRender()` hides the lists and draws the builder in `#sd-theme-drawer-builder` under a quiet "Back to the themes" (`bi-arrow-left`); back and "Cancel" both run `look-cancel` / `pal-cancel`. One builder at a time.
- Closing a builder with the focus in it puts the focus on the worn card of its kind, else on its dashed tile (`data-sd-kind` on the builder box; before #14240 it fell to the page).
- `_sdThemeBuilderClose()` drops the builder's state and its try on the canvas; closing the drawer and "Undo" run it too, so the canvas wears the chosen pair again.
- "Save the look" / "Save the palette" save the file as before, wear it (`_sdThemeChoose()`) and go back to the lists; the picker is updated so the new item shows under "Yours".
- The builders' buttons are look A's (`pg-button-ghost` "Cancel", `pg-button-fill` save); in the drawer their fields stand one a row.

## What did the close-out leave?
- `_sdThemeSuggestions()` keeps only the template's `pairs` and redraws nothing but the drawer's picker; the request's answer still carries `palettes` and `looks` ([[design-template-suggested-theme]]).
- The old pickers' texts ("Suggested for this template", "All looks", "All palettes", "Your colours", "Template's theme", "Template's palette", "Plain Bootstrap 5.3, as it comes.") stay in the language shards: no code reads them, and no tool removes a key.

## Where is it tested?
- `tests/designer_theme_drawer_test.php`: the row and its button, the cards gone, Settings closed before the drawer, the head row's button, the tile event, the builder in place of the lists, the try dropped on close.
