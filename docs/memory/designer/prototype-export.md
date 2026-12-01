---
name: prototype-export
description: The Prototype view's "Export site map…" (PF7): the dialog, the printed sheet in a hidden frame built with textContent, the CSV (BOM, formula guard), PH.siteMapRows() and siteMapCsv()
---

## Where is it?
- More › "Export site map…" (last row, after "Shortest path…") opens the dialog "Export site map" (`_sdProtoExportOpen()`, `#sd-proto-export`): the line "The pages of this design by clicks from the start page.", then Close (text), "Download CSV" (subtle, the quiet rank) and "Print or save as PDF" (outlined). With no page frame the line reads "The map has no pages to export yet." and both are disabled.

## Which rows do both outputs hold?
- `PGProtoHotspots.siteMapRows(laid, status)` over `_sdProtoPathMap()` (the whole layout, folded pages included), the same in Flow and Site map: a row a page frame `{ id, name, address, title, status, clicks, out, in, problems }`.
- Order as the site map: by clicks from the start page over `pageLinks()` (a page's links, a shared part's for the pages placing it, a widget's `reaches`), each level in the order of the pages it hangs under (the core's `tree()`), the unreached last with `clicks` null. An e-mail page is left out as the site map leaves it, unless it is the start; a page hidden from the operator is not in the layout.
- `status` is a function of the frame (or a map by frame id) giving the tab's facts: `statusOf()`'s input, `address` (`_pgPageAddress()`), `title` (`page_title`). `out` and `in` count as `tabCounts()`; `problems` = links without a target + broken links + 1 when unreached (`problemsOf()`).

## How is it printed?
- A hidden same-origin `iframe` (`#sd-proto-print`, 0 × 0) whose document is built with DOM nodes and `textContent` only (a name or title is data, never `innerHTML`), then `contentWindow.print()`: no window opens, so no pop-up blocker meets it. The frame goes on `afterprint`, else a minute on.
- The sheet: the design's name (`#sd-style-name`) and the date, then a heading a level (`_sdProtoLevelLabel()`: Start, 1 click, N clicks, No link leads here) and a box a page with its name, title, address and status word. Light whatever the studio's theme; a level breaks across sheets, a box never (`break-inside: avoid`). No page pictures.

## What is the CSV?
- `PH.siteMapCsv(rows, { head, status })`: a byte order mark, the heads Page, Address, Title, Status, Clicks from Start, Links out, Links in, Problems, a row a page, CRLF. `PH.csvCell()`: a cell starting with `=`, `+`, `-` or `@` gets a leading apostrophe; one with a comma, quote or line break is quoted, quotes doubled.
- Downloaded as a Blob, named `<design name>-site-map.csv` (the name as typed, without `\ / : * ? " < > |` and control characters; "design" when empty).

## Which tests?
- `test_proto_hotspots_site_map_rows` (levels, an unreached page, an e-mail page, one page, the escaped cells, the CSV), `test_proto_hotspots_view_export_site_map` (the row, dialog, frame without `innerHTML`).

Related: docs/memory/designer/prototype-site-map.md, docs/memory/designer/prototype-status-lens.md, docs/memory/plans/prototype-features.md
