---
name: bug-hunt-areas-prototype-share-visitors
description: Bug hunt of the Prototype view after PF5-PF9 (2026-12-01): flow in the viewer, Visitors lens, Export site map, pages opened; six faults fixed, what read clean
---

## What was hunted?
- The steps of plan prototype-features that landed on 2026-12-01: a flow played and shared (PF5, #12648), the Visitors lens (PF6, #12669), "Export site map…" (PF7, #12686), pages opened on a share link (PF9, #12746). Files: `prototype.php`, `includes/fn/prototype.php`, `prototype_links.php`, `prototype_visitors.php`, `pg_proto_hotspots.js`, `pg_graph_canvas.js` (the arrow's note) and their parts of `style_designer.src.js`.
- Opened on a sandbox: the template "pinegrap-playground" installed from the CLI, five pages moved to the drafts folder, two flows, views and clicks written into the rollups, a share link opened by a browser with a normal user agent. 1,440 and 390 px; the viewer light and dark, the studio with the panel set light and dark.

## What did it fix?
- The site map CSV let a cell starting with a tab or a carriage return through: `PH.csvCell()` now guards them as `pg_csv_formula_guard()` does (`core/csv-formula-guard.md`).
- A click count stood beside the target's left edge even when the routed arrow came into another edge (seen: "60 clicks" floating beside a page its arrow entered from below). `curve()` and `path()` of `pg_graph_canvas.js` give the end and the way the last leg runs; `noteDraw()` puts the words outside that edge.
- On a phone a played flow's bar pushed "Next page" to a second row, away from "Previous page" and the chooser. The count or "Off the path", the way back and "Leave the flow" are one group (`.pg-proto-where`) taking the row under them; the chooser gives way.
- The viewer's page chooser had a dark arrow on its dark field in a dark colour scheme: Bootstrap draws the light arrow only under `data-bs-theme="dark"`, which the viewer does not set; its own style gives it under `prefers-color-scheme: dark`.
- The Export site map dialog opened light and pinned under the toolbar in the dark studio: it is centred and drawn on the chrome's tokens as Share prototype beside it (`sd-chrome-dialog`, `data-bs-theme="dark"`).
- The Visitors lens wrote "1 views" and "1 clicks": one reads "1 view", "1 click".

## What read clean?
- The pages-opened count: one conditional UPDATE, a GET from a person only, never the password form, a fallback page, a page behind a sign-in on a link for anyone, a phone or bundle link; the session note; the dialog's count over the design's drafts, names through `esc()`.
- A flow's start on a share link, the use counted only with no page named, the step carried by frame clicks, "Back to page N" held to the flow, a flow with no draft left listed disabled.
- `prototype_visitors`: hidden pages left out for content-level operators, views by page id; `visitorEdges()` sums by the tab an address opens; the legend's three states and "Open Features".
- The printed sheet built with `textContent` only, light whatever the studio's theme; the CSV's columns, BOM and CRLF.

## What was not a fault?
- A headless browser opens a share link without counting a page or a use: `waf_classify_bot()` reads it as a bot, as designed.
- The CSV saved as "download" in the cloud container: Chromium there drops a non-ASCII file name (an ASCII one is kept); not the code.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/prototype-overview.md
