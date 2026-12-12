---
name: designer-custom-spacing-steps
description: What steps CD1-CD4 of the plan designer-custom-spacing build: where margin and padding go as CSS, the Spacing box, the canvas bands and the layout lines in a design without Bootstrap
---

## Where is the list?
- In `designer-custom-spacing.md`, with what the plan never does and what every step keeps.

## Where does the CSS go? (CD1's writer, used by CD2)
- On the element's custom style rule (`designer/custom-style.md`): `margin-top` … `padding-left` as declarations of `.pgs-xxxxxx`, the base rule for XS and one `@media (min-width: …)` rule a larger size, written through `PGSizeStyle` as Width and Height are (`designer/designer-size-per-screen.md`). The class is made at the first value.
- A side the element's own style list (`props._styles`) holds moves into the base rule in the same undo step: an inline value would beat every rule.
- Where a custom style is off (a system widget, a shared component, a component placement): one value for every size in the style list, no size chooser.
- Read: the rule's side declarations, and `margin` / `padding` shorthands of one to four values; writing a side of a shorthand writes the four sides in its place. A larger size over a smaller one, as the browser applies them.
- Values: any CSS length, `auto` on margins, a `var(--…)`; a bare number is px; a value with `;`, `{` or `}` is refused.
- Drag and arrows step 0, 0.25rem, 0.5rem, 1rem, 1.5rem, 3rem (Bootstrap's scale, so both kinds of design space alike) and show px.

## What does CD1 build? (screen)
- A pure writer and reader beside `PGSpacingBox` in the part `spacing` (a new `assets/js/pg_spacing_css.js`), chosen by the host (`_sdSpBoxHost()`). `_sdHideBootstrapControls()` keeps `.sd-bm-wrap` and still removes the ten class rows.
- The box is today's box: outer and inner, four sides, the size chooser, Shift for the opposite side, Alt for all four, grey for a value from a smaller size.
- A side shows its length ("24px", "1.5rem") where a Bootstrap design shows the step. A side whose drawn value differs from the rule's, because a rule of the design's stylesheet wins, is grey with the tip "Set by the design's stylesheet".
- Tests: every side at every size written and read back, shorthands, the moved inline value, the refusals, the wiring.

## What does CD2 build? (screen)
- `_sdBandsNode()` loses its Bootstrap condition. A drag or an arrow writes through CD1's writer for the size the canvas width stands for (`PGCanvasBands.sizeFor()`).
- The label reads "24 px" without a step number; equal gaps, Shift, Alt, Escape and the first-use line as today.
- Measured again with 1,500 cards in the frame; the figures go into the PR and `designer/designer-canvas-guides-bands.md`.

## What does CD3 build? (screen)
- In a design without Bootstrap Shift+G draws the page's own content box, not Bootstrap's container: the first centred element with a `max-width` under the canvas width (its edges and centre line), the canvas edges when there is none.
- Columns only where that element is a CSS grid, from its computed tracks.
- Measure is opened on a custom design and fixed where it fails.
- Files: `pg_canvas_guides.js`, `style_designer_guides.js`, the core's `// ── Canvas guides: the switch and the layout lines`.

## What does CD4 do?
- `designer-spacing-box.md`, `designer-canvas-guides-bands.md`, `-lines.md`, `-overview.md` and `design-framework.md` say what a design without Bootstrap gets; the plan's two files are deleted.
