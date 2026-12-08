---
name: office-pptx-design-inheritance
description: What the design file reader takes from a slide's layout, master and presentation (PR #12474): placeholder and default text styles, master and layout shapes, shrink-to-fit text
module: office_pptx_design
---

## Why was this added?
- A bug hunt (PR #12474) found the Slides tab and Open a design file drawing a PowerPoint deck wrong: a title placeholder whose runs write no size at 18 pt in black (invisible on a dark theme), a text PowerPoint shrank to fit overflowing its box, and a master's logo or bar missing on every slide. Canva files write all of it on the slide, so they looked right.

## Where does a run's unwritten style come from?
- `pg_pptx_design_text_lists()` lists the list styles, the nearest first: the body's own `a:lstStyle`; for a placeholder the layout's and then the master's placeholder of the same idx (any type for a body) or else the same type, then the master's `p:txStyles` (`titleStyle` for title/ctrTitle, `bodyStyle` for body, subTitle, obj and no type, `otherStyle` for the rest); for any other shape the presentation's `p:defaultTextStyle`.
- `pg_pptx_design_text_level()` gives a level's `algn` from the nearest list that writes one and its `defRPr` the farthest first; `pg_pptx_design_run_style()` lays them under the run's `a:rPr`. A paragraph's own `algn` still wins.
- A shape style's `fontRef` colour (PowerPoint's white text on an accent shape) lies over the inherited list styles and under the body's own list style and the run (`pg_pptx_design_font_ref()`, PR #14331); its font is not read.

## Where does a paragraph's list marker come from?
- Since PR #14371 (a list had lost its bullets): `pg_pptx_design_bullet()` takes the first `a:buNone` (none), `a:buChar`, `a:buAutoNum` or `a:buBlip` of the paragraph's `a:pPr`, then of the level in the list styles above; the bullet font (`a:buFont`, `a:buFontTx`) likewise.
- A title has none; a shape that is no placeholder only its own `a:pPr` / `a:lstStyle`'s, so a box the .pptx writer saved (marker in its text) gets no second one.
- `pg_pptx_design_list_marker()`: a character as written; a symbol font's (Wingdings, Symbol…), a private-use one and a picture bullet are "•". Numbers count per level from `startAt`, anew after a shallower paragraph or a same-level one not numbered alike; an empty paragraph is skipped.
- `pg_pptx_design_list_number()`: 1, a/A, i/I as "1.", "1)", "(1)" or "1"; another type "1.". `marL`/`indent` not read.

## Where do a placeholder's anchor, insets, wrap and autofit come from?
- Since PR #14331: each `bodyPr` attribute (`anchor`, `lIns`..`bIns`, `wrap`) and the autofit element from the nearest that writes it: the slide's own body, the layout's placeholder, the master's (`pg_pptx_design_placeholder_holders()`, the same match as the list styles). Before, an empty slide `bodyPr` read as top, and every title was drawn too high. A shape that is no placeholder inherits none.

## Which colour map is used?
- The master's `p:clrMap`, replaced by the nearest `p:clrMapOvr` `a:overrideClrMapping` of the slide, then its layout (`pg_pptx_design_map_override()`, PR #14331); `a:masterClrMapping` keeps the one above. A dark section layout's text is then light.

## Which master and layout shapes are drawn?
- Their own spTree shapes, under the slide's: the master's, then the layout's. Their placeholders never (they are prompts). Pictures are found through that part's relationships.
- A slide with `showMasterSp="0"` draws neither; a layout with it drops the master's. They count toward the slide's element limit and land as layers in the canvas too.

## How is shrink-to-fit text drawn?
- The reader's text element has `scale` (`normAutofit fontScale` / 100000, else 1) and `line_reduce` (`lnSpcReduction` / 100000, else 0); `style.size` stays the file's.
- The mapper (`pg_pptx_canvas_text()`) draws the size times `scale` and the line height times 1 − `line_reduce`.

Related: docs/memory/platform/office-pptx-design-reader.md, docs/memory/platform/office-pptx-canvas-mapper.md, docs/memory/platform/office-pptx-slides-preview.md
