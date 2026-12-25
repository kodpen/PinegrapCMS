---
name: designer-blocks-drawing-faults
description: Faults a ready block's own rule makes (oval picture, lost overlap, white filmstrip, lines gone in dark, pill corners, small picture on the canvas) and the rule text that avoids each
---

## What was wrong in the Restaurant, Wedding and Photo blocks?
- Fixed in one go for #17458, seen on the canvas and a published page. `tests/designer_blocks_drawn_as_meant_test.php` reads the three files for all of it; other families were gone through for the small line above a title only (#18698).
- A design saved before gets the corrected rules, not the corrected markup, from an upgrade step (`block-rule-fixes.md`).

## Why does a round or cut picture become a tall oval?
- The Image element prints the size set in Options as `width` / `height` attributes. A rule with `width: 100%; aspect-ratio: …` leaves that height standing (670 x 1000 px), without a size set it looks right. Write `height: auto` beside every `aspect-ratio` on an `img`.

## Why does a small picture not fill its place on the canvas only?
- The canvas shrinks an image's wrapper to the picture unless the image has `w-100`. Give the class even where the rule says `width: 100%`.
- A `>` between two nodes in a rule never matches on the canvas ([[designer-block-style]]): the filmstrip's frames were squeezed there on a phone.

## Why did an overlap or a line land in the wrong place?
- Bootstrap's margin classes are `!important`: `mt-4` on the invitation card undid the rule's negative margin. The space on a small screen is the photo's `mb-4 mb-lg-0`.
- A `.row` with `g-3` has a negative top margin: a line on it ran through the heading above. `mt-0` on the row stops it.

## Which colours and shadows are safe in a rule?
- A thing that is dark in both modes (film) takes `--bs-black` / `--bs-white`; `--bs-emphasis-color` and `--bs-body-bg` swap in dark mode.
- A line, ring or bar in the theme's colour: `var(--pg-primary-line, var(--bs-primary))`. The bare primary of an ink palette (Ink & Sand, Warm Mono) is as dark as a dark page. A soft hairline mixes that shade 40% with transparent under `@supports`.
- `--bs-box-shadow*` stands alone in `box-shadow`: Paper sets it to `none`, which makes a list of shadows invalid, so the plate lost its rim. Draw the rim as a border.

## Which classes follow the look?
- No `rounded-pill` on a button or badge ([[design-template-look-wins]]).
- The small line above a title is `text-body-secondary`: `text-primary` without a palette is 3.4:1 on a dark page and 4.3:1 on `bg-body-tertiary` ([[designer-blocks-small-primary-text]]). A button on such a band is filled, not outline.
- No block writes `btn-outline-primary`: 3.4:1 on a dark page without a palette ([[designer-blocks-outline-buttons]]).

Related: docs/memory/designer/designer-block-theme-colours.md, docs/memory/designer/designer-blocks-overview.md
