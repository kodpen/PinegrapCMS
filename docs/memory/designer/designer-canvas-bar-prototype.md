---
name: designer-canvas-bar-prototype
description: The canvas bar's Prototype mode (DP24 #10507, rebuilt PM2 #12425): its zones left to right, Problems, View, More, Play and Share, where each old control went, zoom per mode, keys, folding
---

## What does the bar show in Prototype mode?
- `_sdProtoOpen()` calls `_sdCanvasBarMode(true)`: `#sd-bp-bar` gets `sd-bp-proto`, the canvas zones and tools hide, the `.sd-bp-pv` zones show (D59). `_sdProtoBuild()` adds them once, at the first opening. No Close button: the switch's Design side or Escape closes the view.
- Left to right: the switch "Design | Prototype"; the map zone `.sd-bp-pmap` (the count `.sd-bp-pcount` "N pages · N links", role status; "Problems"; − "N%" + and "Fit"); `.sd-bp-pview` ("View"); `.sd-bp-pmake` (the "Sketch" switch, "New page"); `.sd-bp-pfind` (the magnifier "Search pages and links (Ctrl+F)", "More"); a spacer; `.sd-bp-pshow` ("Play", "Share", and under 768 px the "Links" drawer button `.sd-proto-links-btn`).
- One row, never two: too narrow, it scrolls sideways.

## What does "Problems" do?
- `_sdProtoProblemsMark()`: quiet "No problems" with a tick; amber "Problems · N"; red when a link is broken. It opens the one list (designer/prototype-problems.md).

## What are View and More?
- Menus on the overlay host (`_sdProtoBarMenu()`): a switch keeps the menu open, an action closes it.
- View: "Arrange by" (prototype-site-map.md), "Show on pages" (prototype-status-lens.md), "All arrows" (`pg_proto_all_edges`, designer/prototype-focus.md), "Shared parts" (`pg_proto_shared`, designer/prototype-widget-in-page.md), "E-mail pages" (`pg_proto_emails`), "Map legend" (`pg_proto_legend`, designer/prototype-far-and-states.md).
- More: "Tidy up" (asks first, designer/prototype-arrangement.md), "Read the links again" (`_sdProtoLoad()`), "Shortest path…" (designer/prototype-shortest-path.md), "Export site map…" (prototype-export.md).
- `_sdProtoBarMenuKey()` runs first while a menu is open: Escape closes the menu, never the view; the arrows move between rows.

## What are Play and Share?
- Outlined, icon and word kept down to 768 px; Publish in the top bar stays the screen's one filled button.
- Play: the viewer at the selected page, else the first; hidden when there is none (designer/prototype-viewer-missed-click.md).
- Share: `_pgPrototypeShareDialog(_sdProtoShareStart())`, the selected frame's page when it is a saved draft, else 0; shown by the Preview menu row's rule (`_pgPrototypeShareReady()`). The dialog is drawn on the chrome's `--sd-*` tokens (`.dialog.sd-chrome-dialog`); its labels unchanged. The Preview menu's row stays.
- View mode or a tab locked by another editor: Sketch, New page and Tidy up are disabled; Play and Share stay (`_sdProtoPlayState()`).

## Where did each old control go (S9)?
- "N broken" and "N to check": the Problems button. "Suggest targets · n": the head action of "Links without a target" in the Problems list. "Links" and "Comments": the side panel's tabs (designer/prototype-screen.md). "All arrows": View. "Tidy up", "Read the links again", the path button: More. No control left the view.
- "All" (back from a frame zoomed to) stays in the canvas's corner (designer/prototype-zoom.md).

## How do zoom and the keys behave?
- Each mode keeps its own zoom (D59): − / % / + / Fit drive `_sdProto.canvas.view`; a click on it goes back to 100%.
- `initKeyboard()` skips `#sd-proto` and `.sd-bp-bar.sd-bp-proto`: a Delete or Ctrl+Z on a bar button never reaches the canvas's element (K4).

## How does it fold?
- As in Design mode (`_sdCanvasBarFold()`, designer/designer-narrow-screen-bars.md): the count first, then the words (`.sd-vb-txt`) of Sketch, New page, View and More; their tips stay. No control hides.

## How is it checked?
- `tests/designer_canvas_bar_test.php`: `test_designer_canvas_bar_prototype_mode`, `_prototype_comments`, `_prototype_menus`, `_prototype_screen`.

Related: docs/memory/designer/prototype-screen.md, docs/memory/designer/prototype-problems.md, docs/memory/designer/designer-canvas-bar.md
