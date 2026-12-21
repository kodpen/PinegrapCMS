---
name: widget-parts-selectable
description: Plan (owner 2026-12-20): the Data view and every system widget part still drawn as one placeholder are found and opened into elements picked in the tree, the HTML and by a click; steps WS1, WS2
---

## Why?
- Owner (2026-12-20, channel message 4725): the Data widget's "Data view" part goes against the Studio's component logic: every piece of it is to be picked in the Overview tree, in the HTML view and by a click; today it is one placeholder. It and the system widgets like it are found and corrected.
- It continues the opening of closed blocks (`designer/canvas-closed-blocks.md`, decisions product-48 and product-54): CB0 to CB10 ended in 2026-11; the Data widget (#15984) and other parts came after and were not measured against it.

## WS1: the census (memory only, no product code)
- Read every `section` name the canvas knows (`_sectionLabels` in `style_designer.src.js`, about forty names on 2026-12-20, most "filled by the backend") and every system widget kind (`SW_TYPES`).
- For each part say: which kind holds it; drawn on the canvas as one piece or as elements; whether its panel has "Convert to design elements"; if one piece, which line of "What stays closed" in `canvas-closed-blocks.md` keeps it (the person's own code, markup kept by rule, output that depends on the request) or none.
- A part with no rule keeping it is "to open": name what its output holds today, piece by piece, and a size guess (small, one step, several).
- For the Data view, read `data_view.php` and `widgets_data_view.php` and write its pieces as printed today: the heading, the chart with its legend, the table's head and rows, the count, the empty line, the staff line.
- Parts added after CB10 are read first: `data_view`, `bookings`, and whichever a search of the merged PRs since 2026-12-01 shows.
- Output: `designer/canvas-closed-blocks-census-2.md` (and a second file if 4 KB is not enough). One worker; the PR lands alone.
- After it the architect writes the opening steps into this file, the Data view first. No worker opens a part before its step is written.

## WS2: the Data view as elements (written out after WS1; the frame binds)
- The part stays the view's wrapper and stays required; inside it the view is a tree of bound nodes, each picked in the tree, the HTML view and by a click.
- The table: a head row and a body whose rows are a loop over the records; the cells follow the columns chosen in the widget's panel (a list inside the row, as a list inside a record is today).
- The chart: its box, heading and legend are elements; the drawing itself is one element, sized and styled as a picture is: its bars are data, not parts.
- The count and the "no rows" line are text elements with flags; the staff line stays the server's and is not designed.
- "Only JSON" draws no layout, as today (`designer/data-view-widget-json.md`).
- A saved page keeps its one-part layout and its output until "Convert to design elements" on the part's panel; a newly placed Data widget gets the tree. The tree's output is compared with today's in a test (`designer/system-widget-change-checklist.md`).
- The canvas draws it with the designing person's rows, as today (`designer/data-view-widget-canvas.md`).
- No schema change; a need for one goes to the architect.

## Which steps are there?
- WS1 (S) The census written above: memory only, no product file; given out now, one worker.
- WS2 waits for WS1 and, where it touches `style_designer.src.js`, for WB2 of `plans/widget-options-beside-part.md`; the architect writes its step line after the census.

## Close-out
- Each opening writes its own file in `designer/` and corrects `canvas-closed-blocks-widgets.md`; `data-view-widget.md` and `bound-section-part-canvas.md` are corrected by WS2; this file is deleted with the last step.

Related: docs/memory/workflow/decisions-made-product-269.md, docs/memory/designer/canvas-closed-blocks.md, docs/memory/designer/data-view-widget.md
