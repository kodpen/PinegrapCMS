---
name: block-bars-theme-height
description: Bars of ready blocks on a site whose theme file sets .progress to height auto (the older starter themes): why they vanished, the min-height on the fill, pg-progress-fill, a height given in the Studio
---

## Why was a block's bar not drawn on some sites?
- `theme-foundrygreen.css`, `theme-blue.css`, `theme-maroon.css` and `theme-orange.css` set `.progress { height: auto; }` and load after the design's styles. The track was then as high as its content, and a fill without text has none: 0 px (#21276). The theme files stay as they are; sites own their copies.

## How does a block hold its bar open?
- The block's rule gives the fill (`.progress-bar`) a `min-height`; the theme does not set one.
- `pg-progress-fill` on the track, beside `progress`: `min-height: var(--bs-progress-height)`, so the bar has the look's or Bootstrap's height. In `carrental-cover`, `construction-progress`, `maintenance-centered`, `menu-origins`, `skiresort-snow`. No fixed height: looks set the variable.
- `pg-progress-8` (figures, weather) and `pg-scroll-progress` carry it in their own rule.
- The Progress component (`pg-progress-18`) has its percent as text in the fill, which holds it open: 18 px, 24 px on those themes.
- An empty meter needs a fill as well: the full cover of `carrental-cover` holds a `progress-bar` with no width.
- A new block with a bar: `progress pg-progress-fill` and the rule in its needs. `tests/designer_progress_bar_height_test.php` reads every track of the sources.

## Does a height given in the Studio still win?
- Yes, it is an inline style on the track: 40px stretches the fill, 6px cuts it (`.progress` hides what runs over). Measured without a theme and on the four, all the same.
- A height set by a class of the User Styles loses to `height: auto` on those themes, as before: the theme file is last.

## Which saved designs are put right?
- Those with `pg-progress-8` or `pg-scroll-progress`: both have a row in the block rule list (`block-rule-fixes.md`), with no step of their own, as `pg-map-list`.
- A saved block that used a bare `progress` keeps its markup and its fault; the class `pg-progress-fill` or a height set in the Studio helps.

Related: docs/memory/designer/block-rule-fixes.md, docs/memory/designer/designer-canvas-theme-order.md
