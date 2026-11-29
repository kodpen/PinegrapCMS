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
- Not read: bodyPr insets or anchor from the layout or master, a slide's `clrMapOvr`, a shape style's `fontRef`.

## Which master and layout shapes are drawn?
- Their own spTree shapes, under the slide's: the master's, then the layout's. Their placeholders never (they are prompts). Pictures are found through that part's relationships.
- A slide with `showMasterSp="0"` draws neither; a layout with it drops the master's. They count toward the slide's element limit and land as layers in the canvas too.

## How is shrink-to-fit text drawn?
- The reader's text element has `scale` (`normAutofit fontScale` / 100000, else 1) and `line_reduce` (`lnSpcReduction` / 100000, else 0); `style.size` stays the file's.
- The mapper (`pg_pptx_canvas_text()`) draws the size times `scale` and the line height times 1 − `line_reduce`.

Related: docs/memory/platform/office-pptx-design-reader.md, docs/memory/platform/office-pptx-canvas-mapper.md, docs/memory/platform/office-pptx-slides-preview.md
