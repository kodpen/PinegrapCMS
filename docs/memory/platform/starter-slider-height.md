---
name: starter-slider-height
description: Classic sample site's full screen slider keeps its height before FlexSlider starts: one grid cell in the four themes, slider-ready set by scripts.js, no script or refused script
---

## Why did the text under the slider jump?
- Until FlexSlider starts, the slides of `section.cover.fullscreen.image-slider` stood one under another; under 768 px their height is `auto`, so at 390 px the section was 948 px high and fell to 474 px when the script ran. Layout shift 0.18 on `home-1`, 0.43 on `home-agency-2` (#18026).

## What keeps the height now?
- The four `theme-*.css` of `data/backups/english_default/files/`: inside `@media (scripting: enabled)`, while the section has no `slider-ready` class, all slides share one grid cell and only the first shows. The cell is as high as the highest slide, which is the height FlexSlider gives. Shift after: 0.0003 and 0.002.
- `scripts.js` adds `slider-ready` to every `.image-slider` right before the sliders start, outside the check for FlexSlider.

## What happens without a script?
- JavaScript off: the media query does not hold, the slides stand one under another as before.
- FlexSlider refused or not fetched (it comes from a CDN): `slider-ready` is set all the same, so the slides stand as before; the page moves once then.
- A browser that does not know the `scripting` query behaves as before.

## What is not covered?
- Other sliders (`image-slider` in a column, thumbnails, logos) are not touched.
- From 769 px `scripts.js` takes the menu's height off the first full screen section (800 to 700 px in a 1,280 × 800 window). The section ends under the fold, so nothing in view moves.
- Running sites keep their own theme files and `scripts.js`; no upgrade step.

Test: `tests/starter_slider_height_test.php`.

Related: docs/memory/platform/starter-site-defaults.md
