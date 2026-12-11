---
name: theme-picker-hunt
description: Bug hunt of the theme picker (#15048): the Studio drawer, the New design window, the catalogue; what was fixed, what read clean, what was left
module: design_themes
---

## What did the hunt of 2026-12-11 look at?
- `assets/js/pg_theme_picker.js`, the drawer functions of `style_designer.src.js` (`_sdThemeDrawer*`, `_sdThemeWear`, `_sdThemePickerLoad`), `pg_theme_picker.src.css`, `style_designer_theme_drawer.css`, the New design window's row (`pg_designer_template_theme_picker()`). Opened on a sandbox at 1,440 and 390 px, light and dark, as Administrator and as a Manager.

## What did it fix (#15048)?
- A content-level operator (Manager, User) had the top bar's "Theme": a pick wore on the canvas, their save kept page content only, so it was lost. The button is hidden and the drawer refuses to open for them.
- The drawer's head cut the worn pair's name ("Bootstrap · Modern Y…"); it wraps.
- Look and palette cards three a row cut long names ("Hap (tam yu…", "Sıcak Tek Re…"); they wrap.
- A failed load of the picker's script said "Try again." with nothing to press; a "Try again" button loads again.
- The fold said "17 looks, 34 palettes" over "All 18" / "All 35" chips; it counts as the chips do.

## What read clean?
- Keys (arrows, Home, End, Space, Enter, Escape in the search), focus kept over a redraw, "Undo" kept over a second opening, the pick → inputs → canvas → ring round trip, "Show all 12", the New design window's "Change" and first card, the dark cards.

## What was left?
- Not seen on screen: the installer's Design step (needs a fresh install; its picker call shares the script and stylesheet fixed here).
- The search redraws the whole picker on each key (focus and caret are put back); no fault seen in Chromium, a phone keyboard was not tried.
