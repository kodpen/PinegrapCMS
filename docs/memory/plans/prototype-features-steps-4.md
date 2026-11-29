---
name: prototype-features-steps-4
description: Plan prototype-features, PF7 and PF8 and what waits: Export site map as a printed sheet and a CSV, the View and More menus at the end, the close-out's files, pages opened on a share link
---

## Where is the plan?
- `prototype-features.md`. `PH` is `assets/js/pg_proto_hotspots.js`.

## PF7: how is the screen put together? (board F7)
- "More" gains "Export site map…". It opens a small dialog "Export site map": the line "The pages of this design by clicks from the start page.", the outlined button "Print or save as PDF", the quiet button "Download CSV" and "Close".
- The printed sheet: the design's name and the date, then the site map by levels, a box a page with its name, its title and its status in words; the last level is "No link leads here". No page pictures; light, though the studio's chrome is dark.
- The CSV's columns: "Page", "Address", "Title", "Status", "Clicks from Start" (empty for a page no link leads to), "Links out", "Links in", "Problems" (a count).

## PF7: where, how it breaks, which test?
- New pure `PH.siteMapRows(layout, status)` from PF2's tree and PF3's `statusOf()`: the rows both outputs are built from.
- The print is a hidden same-origin `iframe` whose document is built with DOM nodes and `textContent`, then `contentWindow.print()`: a page's name or title is data and never reaches `innerHTML`; no window is opened, so no pop-up blocker meets it.
- The CSV is a Blob download named `<design name>-site-map.csv`, UTF-8 with a byte order mark; a cell starting with `=`, `+`, `-` or `@` gets a leading apostrophe.
- Breaks: two hundred pages (a level breaks across sheets, a box never: `break-inside: avoid`); a name with a comma, a quote or a line break; a page hidden from the operator (it is not in the layout); a design with one page.
- Red first: `test_proto_hotspots_site_map_rows` (levels, the escaped cells, an unreached page).

## How do the menus read once everything has landed? (board F9)
- "View": the choice "Arrange by" ("Flow", "Site map"); the choice "Show on pages" ("Nothing", "Status", "Visitors"); the switches "All arrows", "Shared parts", "E-mail pages", "Legend".
- "More": "Tidy up", "Read the links again", "Shortest path…", "Export site map…".
- The side panel's tabs: "Links", "Comments", "Flows".
- A step adds its own row and leaves the others as they stand.

## PF8: what does the close-out write?
- A file a feature in `designer/`: the viewer's device sizes, `prototype-site-map.md`, `prototype-status.md` (`module: prototype_status`), `prototype-flows.md`, `prototype-flows-viewer.md`, `prototype-visitors.md` (`module: prototype_visitors`), `prototype-export.md`; each named in `designer/prototype-overview.md`.
- Corrected: `designer/designer-prototype-viewer.md` (the bar, `flow`), `designer/designer-tab-groups.md` (`flows` in the layout), `designer/designer-prototype-share-links.md` ("Links open"), `visitors/page-clicks-designer-layer.md` (the second reader).
- `designer/prototype-modern-drawing.md` says where a step left the sheet. Deleted: `prototype-features.md` and its four steps files.

## What waits: pages opened on a share link? (board F8)
- A link's row in the "Share prototype" dialog gains "12 of 37 pages opened" and the quiet link "Show pages": the design's pages with a tick or a dash, and when each was first opened.
- It needs one column on `prototype_links` (a list of page ids with their first opening, written when a page is first drawn for the link). The viewer keeps reaching no statistics: this is the link's own row, as `uses` and `last_used_at` are.
- Asked of the owner on 2026-11-29. Until he answers no step exists for it.

Related: docs/memory/plans/prototype-features.md, docs/memory/designer/prototype-shortest-path.md, docs/memory/designer/designer-prototype-share-links.md
