---
name: shared-component-canvas-boxless
description: How the canvas lets a shared component's element stand in a row, flex box, grid, list or table as on the page, and how frames, tag and drop marks follow it
---

## Where does a shared component's element stand on the canvas?
- Where it stands on the page: a direct child of the parent it is placed in. The page prints the component's tree in place of the `shared_ref`, with nothing around it.
- Before #23470 the editor's box stood between them, so a column made a shared component fell under the other column.

## When does the component have no box?
- With the class `sd-part-bare` (`display:contents` on the wrapper, `.sd-shared-inner` and the root's own `<div>`). `_sdPartBarePass()` sets it after each draw, by `_sdPartBareWants()`: the parent is a flex box, a grid or a table part, is in `_SD_PART_BOXLESS`, or the element is inline, floated or placed absolutely.
- Always in a design without the bundled Bootstrap (`_sdFxFlatOn()`), as every wrapper there.
- Never for a system widget, an empty component, or one hidden on the canvas. In a plain run of blocks of a Bootstrap design the box stays: it moves nothing and holds the frame.

## Which elements carry the frame, the wash and the drop mark?
- `_sdPartEls(w)`: the element of a component of one, all of them for a component with a root. `_sdBoxRect()` answers the box round them, so the tag, hover frame and drop side follow.
- "Shared parts" of the View menu washes them with an inset shadow, not a background: a button keeps its colour.

## How do the canvas's `.parent > .sd-wrap` rules reach it?
- `_sdPartTwinCss()` writes each such rule a second time through the component; `:where()` keeps the weight, and `:first-child` / `:last-child` is asked of the component. The sheet gets them (`_sdPartTwinSheet()`) once the canvas has a see-through component: they more than double it (93 KB to about 240 KB).
- The design's own `>`, `+`, `~` and position selectors go through the bridge (`part` of `_sdBridgeCompound()`, [[designer-canvas-selector-bridge]]).
- Bootstrap's `.row > *` and `.table > :not(caption) > * > *` have a rule of their own in `IFRAME_CSS`. A new Bootstrap rule of that kind needs one too.

## What about the space between inline neighbours?
- `_sdSharedRunsInline()`: a component of inline elements counts as an inline child in `_sdCanvasRunGaps()`.

## How is it checked?
- `tests/designer_shared_part_layout_test.php` for the rules. For places: one page with the same case written plain, as a component and as a component with a root; the boxes of the three are equal on the canvas and on the page.
