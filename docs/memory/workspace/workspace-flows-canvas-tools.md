---
name: workspace-flows-canvas-tools
description: The flow canvas's tools: the add rail and its list card; the bottom strip (Undo, Redo, zoom, Fit, Tidy, Data threads, Note, Map), its narrow shape with More under 480 px and its width limit
---

## What changed, and why?
- The flows editor's redraw (`workflow/decisions-made-workspace-47.md`; board A1 of `flows-editor-drawing/editor.html`) gives the canvas the editor's whole width: the left column "Add a box" and the bar's tools left for floating tools over the canvas. Built in FE2 (#11140).
- `.wsf-app` is one column, the canvas from edge to edge; the chosen box's panel is a card over it (FE3, `workspace-flows-side-panel.md`).

## What is the add rail? (drawPaletteRail() in workspace_flow.js)
- 48 px, floating 14 px in from the canvas's top left (`ui.palette` inside `.wsf-main`, not the stage): a filled "+" and one icon button per group of `RAIL_GROUPS` (Message, People and tasks, Logic, Records and tables, System, Values), each the line icon of a box of its group, in the group's colour, its name as tooltip.
- A group the person can add no box of (a member's kinds, the Workspace off) has no icon (`railGroups()`).
- "+" opens or closes the list (`workspace-flows-palette.md`) as a 264 px card beside the rail (`foldPalette()`, `state.paletteOver`, `wsf-palette-over`); a group's icon opens it with the search cleared, that group unfolded at the top and its heading focused (`openPaletteAt()`, `paletteUnfold()`).
- Esc (focus back on "+"), Close, a box added or a click on the canvas beside it closes the card. `pg_wsf_palette` in localStorage is no longer read; the canvas opens with the card closed.
- Hidden in the List view and for a reader; under 768 px "Add a box" opens the card as a page.
- Keyboard: Tab reaches the rail; F6 stops on the open card; the Keyboard list names it (`fl_key_rail`).

## What is the bottom strip? (drawStrip())
- 44 px, centred 16 px over the canvas's bottom, on the floating surface: Undo and Redo (while the draft is edited), a divider, zoom out, the percent, zoom in, Fit, a divider, Tidy with its word (while the draft may change), Data threads, Note (while the draft may change, `workspace-flows-notes-frames.md`), Map (`workspace-flows-tidy-map.md`). `pg-icon-button pg-icon-button-sm`, name as tooltip and `aria-label`; a pressed one by the quiet fill. Its group is named "Canvas tools" (`fl_strip`).
- Redrawn with the bar (`drawBar()`): a run shown has no Undo. Hidden with the List view.
- An embedded drawing (`workspace-flow-embed.md`) has the zoom and Fit alone, at every width.

## What about a narrow canvas?
- Under 480 px of canvas width: Undo, Redo, the percent, Fit, Tidy as an icon, More; at every width 8 px inside the canvas, one scrolling line (`workspace-flows-canvas-strip-narrow.md`).

## What is known not to fit yet?
- Fit (the canvas core, `pg_graph_canvas.js`) keeps 48 px clear of the edges and knows neither the rail nor the strip: a box may be fitted under them.
- It does know the side card: the adapter's `covered(rect)` gives the pixels a card takes from the viewport's right, and `fit()` centres the boxes in what is left (a cover leaving under 240 px is ignored). Before, a run opened with its waiting box fitted under the run's card (screen hunt #13120).
- `freePlace()` steps down by whole grid steps (80 + 32 px), so a box added where another stands stays on the grid (a 72 px box made the step 104 px).

## Where is it tested and shown?
- `test_workspace_flows_canvas_add_rail_and_strip` (Node): the rail's groups and icons, a member's groups, `paletteUnfold()`; no `pg_wsf_palette`, Undo off the bar, no folded column.
- Harness scenario "the add rail floats over the canvas" (`workspace-flows-canvas-harness.md`).
- Design examples: the pattern "Canvas tools" (`pg_look_examples_canvas_tools_pattern()`).

Related: docs/memory/workspace/workspace-flows-canvas-strip-narrow.md, docs/memory/workspace/workspace-flows-palette.md, docs/memory/workspace/workspace-flows-window-bar.md, docs/memory/workspace/workspace-flows-undo.md
