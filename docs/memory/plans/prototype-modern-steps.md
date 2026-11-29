---
name: prototype-modern-steps
description: Plan prototype-modern, the detail of PM1 and PM2: the body class that gives the screen to the map, the panel's rail, the bar's zones and menus, Share's call, where each breaks, the tests
---

## Where is the plan?
- `prototype-modern.md`. Code read 2026-11-29; `SD` is `assets/js/style_designer.src.js`.

## PM1: how does the map get the screen?
- `_sdCanvasBarMode(on)` (SD 8035), called by `_sdProtoOpen()` and `_sdProtoClose()`, also sets and clears one class on `body`, `sd-proto-on`.
- Under it the designer's stylesheet does not draw `#sd-components`, `#sd-panel-right`, `#sd-rail-left`, `#sd-rail-right`, `#sd-ctx-bar` and `#sd-bottom-panel` (markup: `includes/designer_screen.php`, `.sd-body`), and `.sd-iframe-area` takes the row.
- No dock function is called and nothing of theirs is stored (`_sdDockSetDocked()`, `_sdDockSetOpen()`, `sd-dock-*`, `sd-open-*`): closing the view shows the columns as they stood.
- `aside.sd-proto-list` (built in `_sdProtoBuild()`, open class `sd-proto-list-open`, kept in `pg_proto_list`) becomes 320 px with the head button "Hide the panel" and, hidden, the 32 px rail "Show the panel" carrying the Comments badge (`_sdProtoCommentsMark()`). The bar's Links and Comments buttons stay until PM2.

## PM1: where does it break?
- A column open as a drawer (`sd-open-left`, `sd-open-right`) or the bottom sheet (`_sdBpSheet`) when the view opens: not drawn while it is open, back after.
- The first fit runs after the class is set: `fitStart()` measured the old, narrower stage otherwise.
- Each opened once on the sandbox with the columns away: the Sketch switch and its boxes, a comment's pin and "Make a task", the target menu, zoom to a frame and "All", Ctrl+Z reading the map again, P on the canvas (`_sdProtoBack()`).
- Under 768 px the panel is a drawer; the columns are drawers there already and must not open over the map.

## PM1: which test?
- `tests/designer_canvas_bar_test.php`, new `test_designer_canvas_bar_prototype_screen`: the class is set and cleared with the mode, the stylesheet hides the six parts under it, the open and close path names no dock function.

## PM2: how is the bar built?
- `_sdProtoBuild()` (SD 80380) builds the zones of `prototype-modern-screen.md` in place of `.sd-bp-pmap` and `.sd-bp-ptools`. The controls keep their handlers; only their place and words change.
- "Problems" replaces `.sd-proto-broken` and "N to check": its number is `problemsOf()`'s broken links plus `check`, its state red when a link is broken; it opens `_sdProtoProblemsOpen()` (SD 83602), whose "Links without a target" group head gets "Suggest targets".
- "View" is built like the Design mode's View menu (`designer/designer-canvas-bar.md`, switches `.sd-vb-switch`) with "All arrows" (`pg_proto_all_edges`). PM4 adds "Shared parts", PM5 "E-mail pages" and "Legend".
- "More" holds "Tidy up", "Read the links again" and "Shortest path…" (`designer/prototype-shortest-path.md`).
- "Share" calls `_pgPrototypeShareDialog()` (SD 91222) with the selected frame's page when it is a saved tab, shown by the rule of the Preview menu's row (`_sdPreviewMenuBuild()`, SD 91645): roles 0 and 1.
- The dialog is drawn on the chrome's `--sd-*` tokens as the Suggest targets dialog is; no label of it changes.

## PM2: where does it break?
- Escape with a menu or the Problems list open closes that, not the view.
- A content-level operator: no Share; "Tidy up" clears this browser's places only. View mode: Sketch, New page and Tidy up disabled.
- Turkish words are longer: the bar is looked at in Turkish at 1,440 px.
- Before the comments part runs the Comments tab is not drawn; its badge keeps amber while a comment is unread.
- A menu's rows take the arrow keys.

## PM2: which test?
- `tests/designer_canvas_bar_test.php`: `test_designer_canvas_bar_prototype_mode` and `…_prototype_comments` rewritten red first for the new zones; new `test_designer_canvas_bar_prototype_menus`.

Related: docs/memory/plans/prototype-modern.md, docs/memory/designer/designer-canvas-bar-prototype.md
