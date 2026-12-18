---
name: pptx-design-reader-hunt
description: Bug hunt of the design file reader pg_pptx_design_read() (a .pptx opened as canvas layers, the Slides tab): hidden shapes drawn, a file-wide element total, the layout cache's room; what read clean
module: office_pptx_design
---

## What did the hunt fix? (2026-12-18)
- A shape, picture, chart or group hidden in PowerPoint's Selection pane (`cNvPr hidden="1"`) was drawn in the File Manager's Slides tab and opened as a layer by Open a design file. Now `pg_pptx_design_hidden()` skips it and a hidden group's children, uncounted.
- One slide part listed many times in `p:sldIdLst` (a 4 KB file) gave 2000 elements per listing: 100 listings took 228 MB, 500 ran past the memory limit. Now 20,000 elements over the file (`PG_PPTX_DESIGN_MAX_TOTAL`); past it the slides are cut and `truncated` is set.
- Every layout, master and theme read stayed cached for the whole read: a 100 KB file of eight 8 MB layouts held about 1.3 GB of libxml trees, which `memory_limit` does not count. Now the kept parts are held to `PG_OFFICE_MAX_DOM` unpacked bytes; one that does not fit empties the cache first (`pg_pptx_design_part()`).

## How can a tester see a fix?
- Hide a shape in PowerPoint (Home, Arrange, Selection Pane, the eye), save, upload, open the file in the File Manager: the Slides tab no longer draws it, nor does Edit in Artifact Canvas.

## What read clean?
- Group placing: scale by `chOff`/`chExt`, mirror, then turn about the group's middle, nested groups, a child's turn negated by a mirror; a line's ends; EMU rounding once at the end.
- Placeholder places and text styles from the layout and master (by idx, else type); master and layout placeholders never drawn; prompt text never drawn.
- Picture parts: named through the relationships of the part that writes them (slide, layout, master, background); a linked or missing one counted; `pg_office_part_name()` folds `..` inside the package.
- Part sizes: every part through `pg_office_xml()` (`PG_OFFICE_MAX_DOM`), the package through `pg_office_open()`; group depth 32.
- Text reaches the canvas as JSON and the design script writes no HTML; the reader's only message is translated.

## What was left?
- A theme colour written as `a:sysClr` without `lastClr` reads as no colour (the mapper's default then).
- A layout placeholder inside a group gives its place without the group's.
- An `a:bgRef` to a theme's gradient or picture background is drawn as its colour only.

Related: docs/memory/platform/office-pptx-design-reader.md, docs/memory/platform/office-pptx-design-inheritance.md
