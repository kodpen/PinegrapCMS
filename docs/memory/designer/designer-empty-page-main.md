---
name: designer-empty-page-main
description: A Studio page with the design's header and footer around an empty main - when it counts as empty (the "This page is empty" box), a system widget as content, where a drop beside the main goes
module: design_frame
---

## When does a framed page count as empty?
- When it holds only shared components around an empty `main` (`_sdFrameMain()`, `_sdEmptyTarget()`). The question and the three cards show, and "Add a section" and "From a document" fill the `main`. A page built from "Sketch it" takes the frame of the page it was started from, so a drawn header is not built a second time.
- A system widget beside the `main` is content, though it is a `shared_ref` too. Before #22066 the box stayed over it, after publishing as well (#22069).
- The cards' layer is 22: the link marks (20) and spacing handles (21) of the frame would draw over them.

## Where does the first drop go?
- What is dropped from the palette next to the empty `main`, or on the page itself, goes into it (`_sdDropInMain()`, asked by `handleDrop()`), from the canvas and the Overview tree alike: the `main` has little or no height on the canvas.
- Above the header or under the footer it stays where it was dropped.
- A part of the frame stays beside the `main` too: a header, footer, nav or main, or a component starting with one, or one not read yet. Otherwise a page built by hand would get its footer inside the `main`.
- A drop on the header itself goes into the header's component; only one it refuses (a locked header) lands beside it.

## Tests?
- `tests/design_frame_test.php`; tried in Chromium with a mouse drag.

Related: docs/memory/designer/designer-new-page-frame.md, docs/memory/designer/designer-first-tour-help.md
