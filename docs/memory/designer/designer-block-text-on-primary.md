---
name: designer-block-text-on-primary
description: Text a block's own rule puts on a --bs-primary fill reads var(--pg-on-primary, var(--bs-white)), never --bs-body-bg; what each palette writes, which files still differ
---

## Which colour does text on a primary fill take?
- `color: var(--pg-on-primary, var(--bs-white))`, the pair `.btn-primary` uses (`assets/css/themes/bridge.css`). Every palette writes `--pg-on-primary` once, for both modes: `#ffffff`, except Amber and Silver (`#111827`). The fallback is a design without a palette, where the fill is Bootstrap's blue; `--bs-white` stays white in dark mode, and a hex colour is not written in a block rule (`designer-block-style.md`).
- Never `var(--bs-body-bg)`, as the colour or as the fallback: the page's ground is white only in light mode. On a primary fill in dark mode it is 1.02:1 (Warm Mono) to 3.28:1 (Coral) in the palettes with white text, and 3.43:1 without a palette.
- `--bs-body-bg` is right as text on `--bs-emphasis-color`: the two swap together.

## What was wrong?
- The Museum trail's and look-closer list's round numbers (`pg-museum-no`) were dark on a dark fill in dark mode, and white on a pale fill (1.68:1) in Silver's light mode (#17447). App Studio's chosen tab (`pg-appstudio-switch`) had the ground as its fallback, so it failed only without a palette.
- `pg-campsite-marker`, `pg-cn-stages` (construction) and `pg-courses-play` still have that fallback: they read in every palette and are 3.43:1 in dark mode without one.

## Does a saved design get a corrected block rule?
- Only through the list of old rule texts and its upgrade step (`block-rule-fixes.md`); a rule changed by hand stays, and dropping the block again does not replace it. `pg-appstudio-switch`, `pg-campsite-marker` and `pg-cn-stages` are in the list since 11.0.343.

## How is it tested?
- `tests/designer_blocks_on_primary_test.php` reads the two rules and measures 4.5:1 against every palette file and no palette, light and dark.

Related: docs/memory/designer/designer-block-theme-colours.md, docs/memory/designer/designer-block-style.md, docs/memory/designer/designer-blocks-museum.md
