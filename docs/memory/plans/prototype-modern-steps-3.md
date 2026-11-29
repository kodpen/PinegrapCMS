---
name: prototype-modern-steps-3
description: Plan prototype-modern, PM5 and PM6: the e-mail band folded to chips, names readable far away through the graph canvas core, the legend, the four states, the close-out's list of memory files
---

## Where is the plan?
- `prototype-modern.md`. `PH` is `assets/js/pg_proto_hotspots.js`, `GC` is `assets/js/pg_graph_canvas.js` (rules of the split: `designer/prototype-view-rules.md`).

## PM5: how do the e-mail pages stand?
- `layout()` (PH 1005) takes `opts.emails` (the label "E-mail pages") and `opts.emailsOpen`. Pages marked `email` (PM3) leave their band and form the last one.
- Folded (the start): no frame is laid for them; the heading reads "E-mail pages · N" with the action "Show" and one row of name chips under it. Open: frames as in any band.
- A heading's action is new in `GC`: an optional `action` (label, callback) on a heading, drawn by `groups()` with `pgc-` classes. The Flows canvas passes none and draws as before.
- View gets the switch "E-mail pages" (`pg_proto_emails`, this browser). A search hit, a picked link or a problem row inside the folded band opens it first.

## PM5: how do names stay readable?
- `GC` writes its zoom as `--pgc-zoom` on the stage and sets the class `pgc-far` below the adapter's `far` (the view passes 0.35; none given, never set).
- Under `.sd-proto .pgc-far` a frame's head is not drawn; its name stands above the picture, scaled by `calc(1 / var(--pgc-zoom))`: 12 px on the screen at any zoom, cut with an ellipsis to its column's width on the screen. The red and amber counts stay as dots of a fixed size.
- Below 15% only the start, the selected and the hovered frame carry a name: forty names would lie on each other.
- The chrome has no light set (`designer/designer-chrome-tokens.md`); the map stays dark under the light panel theme.

## PM5: the legend and the states?
- The legend is a card over the stage's bottom left corner, outside the zoom, six rows drawn with the map's own marks; its × and View › "Legend" (`pg_proto_legend`, this browser; shown until first closed).
- Reading and failed: a `role="status"` line over skeleton frames; the alert's "Read again" runs what "Read the links again" runs.
- One page: the card's "New page" and "Sketch a page" run the bar's handlers; a content-level operator and view mode get no card.
- Viewing only: the strip stands under the bar while the tab is locked or the design opens in view mode (K2).
- No tour and no first-run overlay (`designer/prototype-modern-research.md`).

## PM5: where does it break, and which test?
- Zoom to a frame from far away and back ("All"); a page opened whole pushing the frames below; a sketch page's own head; a frame the operator moved; 1,440 and 390 px.
- Red first: `test_proto_hotspots_email_band` (folded, open, counts unchanged); in `tests/graph_canvas_test.php` the far threshold and a heading's action; `tests/workspace_flows_canvas_test.php` and the Flows harness stay green untouched.

## PM6: what does the close-out correct?
- In `designer/`: `designer-canvas-bar-prototype.md` (zones, each control's place), `prototype-view.md`, `prototype-list.md` (the panel, the widgets group), `prototype-problems.md`, `prototype-arrangement.md` (the e-mail band, widgets without a box), `prototype-hotspots.md`, `prototype-focus.md`, `prototype-comments-place.md`, `prototype-search.md`, `prototype-shortest-path.md`, `prototype-places.md`.
- New: `designer/prototype-screen.md` (Prototype mode's composition, the body class, the panel and its rail) and `designer/prototype-overview.md`, the cluster's start file: one line a file.
- `designer/prototype-modern-drawing.md` says where a step left the sheet. The decision stays in `workflow/decisions-made-product-124.md`.
- Deleted: `prototype-modern.md`, `prototype-modern-screen.md` and the three steps files. `prototype-features.md` then names `designer/prototype-screen.md` in their place.

Related: docs/memory/plans/prototype-modern.md, docs/memory/designer/prototype-arrangement.md, docs/memory/designer/prototype-view-rules.md
