---
name: design-theme-look-drawing
description: The small drawing of a look (_sdLookDrawing() in the editor, the Themes tab's head row): what it draws from the preview row, where it shows, its test
module: design_themes
---

## What does a look's drawing show?
- A 48×32 SVG drawn from the look's `preview` row (`pg_design_looks()`): a card in the look's corner (a quarter of `radius`), outline (`border`; 2 or more drawn solid) and shadow (`shadow`: crisp line, soft strip, glow, two deep strips, hard offset L), a heading bar half a unit tall per 100 of `weight`, a text line, and a button in its corner (`btn_radius` / 6, 99 = pill).
- `heading`: rounded ends for `rounded`, four cells for `mono`, a foot line for `serif`. The button's label is cut out of it: one line, or three spaced blocks when `caps`.
- Drawn in `currentColor` only, never a palette colour, so it takes the text colour around it; palettes show their own swatches.
- No preview (null) draws Plain Bootstrap: `pg_design_plain_look_preview()` / `_SD_PLAIN_LOOK_PREVIEW`.

## Where is it shown?
- The Themes tab's head row in the Page Design Studio (`_renderThemeHead()` in `style_designer_theme.js`): the design's look in place of the old brush icon, through `_sdLookDrawingOf(key)` from the kit. A custom look draws the look it is based on; no look or an unknown one draws Plain Bootstrap.
- The theme picker's cards draw their own HTML small page (`PGThemePicker.page()`, `theme-picker-script.md`).

## Is there a PHP twin?
- No longer. `pg_design_look_drawing()` drew the New design window's look pills; they went with the theme picker (TP4, #14053) and the PHP twin was removed in the theme picker's close-out. `pg_design_plain_look_preview()` stays as the reference row of Plain Bootstrap.
- Numbers have at most two decimals and no trailing zero; a pill button has no zero-length side.

## What checks it?
- `tests/design_look_drawing_test.php` runs `_sdLookDrawing()` under Node for every look, Plain Bootstrap and edge rows: one 48×32 SVG in currentColor, no broken number, each preview key changes the drawing; and every look has every preview key.

## What does it not tell apart?
- Minimal and Plain Bootstrap draw alike: their rows differ only by a 5 or 6 px button corner.
- A new look needs only its `preview` row; a new preview key is drawn once `_sdLookDrawing()` reads it.

Added in PR #8731.
