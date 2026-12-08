---
name: bug-hunt-areas-office-pptx-design
description: Bug hunt of a .pptx read as a design and opened on the Artifact Canvas (2026-12-08, PR #14331): five faults fixed, what read clean, issue #14333 on bullets, what was left
---

## What was the area?
- `includes/fn/office_pptx_design.php` (the reader), `office_pptx_canvas.php` (the mapper), `office_pptx_slides.php` (the Slides tab), `image_editor_design.php` (action `design_file`) and `assets/js/pg_image_editor_design.js` (the chooser, Import's page, the report line). Line in `bug-hunt-areas-12.md`.

## What did it fix? (PR #14331)
- A catalogue family whose name ends in a style word (Archivo Black, Shadows Into Light) was cut to a family the catalogue lacks and drawn in a stand-in: the longest name the catalogue holds whole is taken first (`platform/office-pptx-canvas-mapper.md`).
- A slide's placeholder wrote an empty `bodyPr`, so every title was read anchored at the top with default insets and drawn too high: anchor, insets, wrap and autofit now come from the layout's, then the master's placeholder (`platform/office-pptx-design-inheritance.md`).
- A PowerPoint shape's white text, written only in its style's `fontRef`, was drawn black on its accent fill: the style's colour now lies over the inherited list styles.
- A dark layout's or slide's colour map (`clrMapOvr`) was not read, so a dark section slide's text was black on its dark background.
- The report's Details listed "Other elements left out" once per unlabelled kind (shape, effect): they are one row, last.
- Tests: `tests/office_pptx_canvas_test.php` (`font_whole_name_first`), `tests/office_pptx_design_test.php` (`placeholder_body_inherited`, `shape_style_text_colour`, `colour_map_override`), `tests/image_editor_design_test.php` (`report_other_once`).

## What read clean?
- `design_file`: the folder checked before anything is read, pages checked against the file's count, the kept package by its owner and kind, pictures by their bytes, cut and flipped with GD (a palette PNG's transparency kept), one part kept once, the room of 300, pictures pointed and lost ones counted.
- The reader's groups (scale, flips, turns), crops from `srcRect` and `fillRect`, lines' ends, theme colours with their modifiers, placeholder places, master and layout shapes; the mapper's units, wrap, lines, arrows and shapes; the Slides tab's stamp and picture bound; the chooser's ticks, keys and scenes.

## What was left?
- Issue #14333: bulleted and numbered lists lose their bullets; writing the bullet into the text touches what translation sends, so it needs a decision.
- Not read still: a colour given as `prstClr`, `scrgbClr` or `hslClr` (a fill of one is dropped), a shape's `grpFill`, paragraph spacing before and after, vertical text, a shape style's `fontRef` font.
- A connector that is not straight (`bentConnector3`, `curvedConnector3`) is drawn straight from corner to corner, as documented in `platform/office-pptx-design-reader.md`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/office-pptx-design-reader.md, docs/memory/platform/office-pptx-canvas-mapper.md, docs/memory/platform/office-pptx-design-inheritance.md
