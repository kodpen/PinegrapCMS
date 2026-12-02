---
name: bug-hunt-areas-prototype-view
description: Bug hunt of the Prototype view's site map (PF2), Status lens (PF3) and Flows tab (PF4) on 2026-12-02 (#12939): five faults fixed, what read clean, what was left
---

## What was hunted?
- The site map arrangement (View › Arrange by, rows by clicks, folds), the Status lens (View › Show on pages, pill, top edge, review mark, comments bubble, filter chips) and the Flows tab (store, limits, twin normalisers, adding pages, badges, the thick path). Files: `pg_proto_hotspots.js`, `pg_graph_canvas.js` (tree, arrangeTree), `includes/fn/designer.php` (flows normaliser), `includes/fn/prototype_status.php` and their parts of `style_designer.src.js` and `style_designer.css`.
- Opened on a sandbox: the Clinic template installed from the CLI (41 pages), site map with the Status lens on, Ctrl+F, a flow, the start page's branch folded; 1,440 and 390 px.

## What did it fix?
- With the Status lens on, a search hit and a page on the shortest path lost their rings: the lens's top-edge shadow rule was more specific. Each ring is drawn beside the edge (`prototype-status-lens.md`).
- A step's page name in an open flow did nothing when its page was folded away in the site map or a hidden e-mail page; it is drawn first (`prototype-flows.md`).
- A page picked from another design could be added to a flow and was dropped by the tab layout save; it now counts as unsaved (`prototype-flows.md`).
- The Links tab's "N clicks from Start" and Shortest path ignored a system widget's `reaches`, which the site map and Problems count (`prototype-shortest-path.md`).
- The PHP flows normaliser kept an id or page id ending in a line end and dropped 14.0; the JS twin did the opposite (`prototype-flows.md`).

## What read clean?
- `tree()` with a loop back to the start, an orphan page, a page reached only from an orphan, an e-mail start page; folds kept per design across a reload (`pg_proto_fold_<style id>`, tab keys `p<page id>` are stable), an inner fold kept when the outer opens, Unfold all.
- `statusOf()`, the chips and their counts, a page with no review, the review read's sequence, `prototype_status` (only counted links, newest verdict, older fingerprint waits).
- Flow limits (20 flows, 30 pages, 60 and 280 characters) on both sides, Duplicate's name, Delete's confirm, a deleted page dropped on read, `flowPath()` skipping a missing frame and keeping its number.

## What was left?
- `pathOf()` steps through an e-mail page, while the site map leaves e-mail pages out of its rows: a page linked only from an e-mail page sits under "No link leads here" yet reads "2 clicks from Start". Not changed: whether an e-mail's link is a click path is a behaviour question.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-prototype-share-visitors.md
