---
name: list-table-phone-scroll
description: How a list on the table driver scrolls below 768 px: the page scrolls instead of the frame, the bar sticks under the top bar, the root of the observers that load rows and pictures
module: list_table
---

## How does a list scroll on a phone?
- Below 768 px the page scrolls, not the frame: no `max-height`, the frame and the rows' box clip sideways only (`overflow: clip`), and the bar sticks under the top bar (`top: var(--pg-navbar-h)`) on an opaque surface while its list is on screen (#12914). From 768 px the frame fills the window as before.
- The observers that load rows (the foot) and thumbnails take `watchRoot()`: the window (null) below 768 px, `.pg-list-table-scroll` from 768 px. `watchPhone()` makes both again when the width crosses 768. Node test `test_list_table_js_watch_root`.
- Selection bar: `list-screen-phone.md`.

Related: docs/memory/ui/list-table-phone.md, docs/memory/ui/list-table-frame-height.md
