---
name: list-table-frame-height
description: How tall a list table driver's frame is from 768 px: measured from where the list starts, or from the sticky top bar when the list sits below other content (fitTop(), #14214)
module: list_table
---

## How tall is the frame?
- From 768 px `.pg-list-table` (`backend.src.css`) is `max-height: calc(100dvh - var(--pg-list-table-top) - 1rem)`, at least 16rem; its rows scroll inside.
- `Driver.prototype.fit()` (`assets/js/pg_list_table.js`) sets `--pg-list-table-top` on start, on resize and on the window's load, through the pure `fitTop(top, view, bar)`.

## Which top does fitTop() pick?
- A list with at least half the window below its top keeps its own document offset, so the whole screen fits the window as before.
- A list drawn lower (under cards or charts) is measured from the sticky top bar (`--pg-navbar-h`, 50 px; 0 where the panel has no bar), so once scrolled into view it fills the window under the bar.

## What did it fix?
- #14214: Firewall › Recent Events (`view_waf_log.php`) draws summary cards and charts above its list; the document offset was near or past the window's height, the frame fell to the 16rem floor and showed about 1.5 rows, the Details panel scrolling the same small box.
- Node test `test_list_table_js_fit_top` (`tests/list_table_js_test.php`).

Related: docs/memory/ui/list-table-layout.md, docs/memory/ui/list-table-driver-browser.md
