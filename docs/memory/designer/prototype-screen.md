---
name: prototype-screen
description: The Prototype view's screen (#12402, #12425): body.sd-proto-on hides the editor's columns; the side panel's Links and Comments tabs, 320/280 px or a drawer, its rail; what must stay
---

## What does Prototype mode take?
- The window from its left edge to the side panel, under the canvas bar. `_sdCanvasBarMode(on)` (called by `_sdProtoOpen()` / `_sdProtoClose()`) sets and clears `body.sd-proto-on`; under it `style_designer.css` does not draw `#sd-components`, `#sd-panel-right`, `#sd-rail-left`, `#sd-rail-right`, `#sd-ctx-bar`, `#sd-bottom-panel` and `#sd-dock-backdrop` (`display: none !important`, as docked rules win otherwise).
- The class is set before `_sdProtoLoad()`, so the first fit measures the wide stage.
- Before (2026-11-29), the view lay over the canvas only: 555 of 1,440 px for the map, the bar on two rows.

## What does it leave alone?
- The docking: no dock function runs and no `sd-dock-*` / `sd-open-*` class or stored choice changes. A column open as a drawer, or the bottom sheet, is hidden while the view is open and open again after (seen at 390 px).
- While a drawer is open its backdrop covers the canvas bar, so the view is opened from code or a key, not the switch.

## How is the side panel sized?
- `aside.sd-proto-list`: 320 px from 1,100 px, 280 px from 768, a drawer over the map's right side below 768 (85% at most).
- Its head ends with the icon button "Hide the panel" (`.sd-proto-side-hide`, `bi-chevron-bar-right`). Hidden, `.sd-rail.sd-proto-rail` (32 px, the editor's rail) stays at the right edge with "Show the panel" (back at the tab last shown) and, once the comments part runs, the Comments button with the same badge as the bar's (`_sdProtoCommentsDraw()`). No rail under 768 px.
- Its head's tabs "Links", "Comments" and "Flows" (designer/prototype-flows.md; `.sd-rcol-tab`; Comments with its badge `.sd-proto-tab-count`, shown once the comments part runs). The bar's Links and Comments buttons left in PM2; under 768 px the bar's "Links" (`.sd-proto-links-btn`) opens the drawer.
- Open by default from 768 px, closed below; Hide, Show and "Links" keep the choice in `pg_proto_list`.

## What trap was met?
- `backend.css` gives every `.pgc-stage` `height: 60vh` on a narrow screen: the map left an empty band under it at 390 px. `.sd-proto-body .sd-proto-stage { height: auto; }` makes it fill the row.

## What must a change keep? (plan prototype-modern, owner 2026-11-29)
- K1 to K9 (`prototype-view-rules.md`). The editor's docking stands after the view closes as before it opened.
- A frame the operator placed, a saved `proto` place, a share link and a comment are never moved or changed by a redraw.
- A real fault stays shown: a link no page answers stays broken, a page no link or widget setting leads to stays listed (`prototype-problems-what-counts.md`).
- The screen needed no schema change and no endpoint (`workflow/decisions-made-product-124.md`).

## Which test?
- `tests/designer_canvas_bar_test.php` `test_designer_canvas_bar_prototype_screen`.

Related: docs/memory/designer/prototype-list.md, docs/memory/designer/designer-canvas-bar-prototype.md, docs/memory/designer/prototype-overview.md
