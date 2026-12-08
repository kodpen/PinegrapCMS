---
name: bug-hunt-areas-theme-picker
description: Bug hunt of the theme picker (plan theme-picker TP3-TP6) on 2026-12-08: four faults fixed, the installer, New design window and theme drawer opened on a sandbox, what read clean, what was left
---

## What was looked at?
- `assets/js/pg_theme_picker.js` and `pg_theme_picker.src.css` whole; `includes/install/design.php` and the Design step's script in `install/index.php`; `pg_designer_template_theme_picker()` and `pg_designer_theme_drawer()` in `includes/designer_screen.php`; the drawer and builder functions of `style_designer.src.js`; the Themes tab's head row in `style_designer_theme.js`; `style_designer_theme_drawer.css`.
- Tests run: `theme_picker_js`, `designer_theme_drawer`, `installer_design_step`, `designer_home`, `design_theme_picker`.
- Opened on a sandbox at 1,440 and 390 px, light and dark: the installer's Design step (`data/config.php` emptied for the run) with "All themes"; the New design window's Template tab with "Change" and the fold; the designer's drawer on the Restaurant template, Settings › Theme's "Change", a palette saved from "Your own colours".

## What was fixed?
- A look or palette saved with "Make your own look" / "Your own colours" in the drawer was worn but not seen: the lists came back on the "All" chip, where one's own never shows, and no card was ringed. The picker now chooses "Yours" when the host wears one's own item that was not worn (`showOwn()` in `set()` and `update()`).
- Closing a builder ("Back to the themes", "Cancel", a save) left the keyboard focus on the page's body. It now goes to the worn card of the builder's kind, else its dashed tile (`_sdThemeBuilderRender()`).
- "Change" in Settings › Theme or the Themes tab with the drawer already open took the pair worn at that moment as the one "Undo" goes back to, and disabled "Undo". The pair and the Light | Dark switch are now set only when the drawer opens from closed (`_sdThemeDrawerOpen()`).
- The installer's four theme cards at 390 px cut both names ("Boots… Modern …", "On… Display Headli…"). A template's pair card now lets the look's name wrap under the palette's (`.pgtp-grid-tpl .pgtp-name`).

## What read clean?
- Pick, Undo, Done, Escape (a search with text is cleared first and the drawer or dialog stays), Light | Dark, the fold, "Show all 12", the chips and the search in all three places; the arrow keys and Space in a card group; the installer's posted fields, its review line and another template wearing its own pair; the New design window's "Use this template" and picture addresses after a pick.

## What was left, and why?
- "Show all 12" in the drawer opens the 11 other ready themes when the template's group already shows one of them: decided wording (`designer/theme-picker.md`).
- The editor's first-visit tour card and its toasts sit over the drawer's "Undo" and "Done" at the bottom right until they go: the editor's tour, not this area.
- Settings › Theme's tabs, "Colour mode" and "Page transition" still use `btn-group` buttons, not `pg-seg`: older than TP6 and a look change, not a fault.
