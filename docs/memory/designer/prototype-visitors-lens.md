---
name: prototype-visitors-lens
description: The Prototype view's Visitors lens (PF6): views under a live page's name, clicks on the selected page's arrows, the legend's states, the read prototype_visitors, PH.visitorEdges()
module: prototype_visitors
---

## What does View › "Show on pages" › "Visitors" show?
- Under a live page's name "1,240 views" (`{var:1} views`, the panel's number format) and a thin bar measured against the most viewed page; a page never saved or a draft says "Not live yet". Shared parts and sketch pages carry nothing.
- The selected live page's arrows carry their clicks ("214 clicks", beside the first arrow into each page) and are drawn 2 to 8 px wide by their share of that page's clicks, with a head of one size (`#sd-proto-arrow-vis`, `.pgc-edge-noted`).
- The legend card adds "Last 30 days", then "No live pages yet.", "No visits in the last 30 days.", or with Clicks and scrolling off "Turn on Clicks and scrolling to see which links visitors press." and "Open Features" (Site Settings, Features, card `pgset-page-clicks`, a new tab) for role up to 2. Views show with the switch off.
- The button reads "View · Visitors"; the lens is kept in this browser (`pg_proto_lens` = 'visitors') only while it is offered.

## Who is offered it?
- `sdDesign.protoVisitors` = `pg_proto_visitors_config()`: whoever may open Visitors (`pg_page_clicks_may_view()`, content-level operators too) on a site whose visitor rollup is there (`pg_visitor_rollup_ready()`); null hides the row. `features` is the Features address or ''.

## Where do the views come from?
- Sub-action `prototype_visitors` (`includes/fn/prototype_visitors.php`, in the content-level allow-list, a clean page-cache sub-action): `{style_id}` gives `{pages: page id => views, from, to, on}` over `pg_page_clicks_designer_window()`, summed from `visitor_content_hourly` by page id, so a page renamed since keeps its views.
- Live pages: the design's visual pages outside the drafts folder and the bins. A page hidden from a content-level operator (`pg_designer_page_access()` 'hidden') is left out with its views (`pg_proto_visitors_fold()`).
- Read on each read of the links (`_sdProtoLoad()`) and when the lens is turned on.

## Where do the clicks come from?
- The Clicks layer's own read `page_clicks` for the selected live page (once a page a map read), only while the switch is on. `PH.visitorEdges(page, read, tabs)` resolves each element's address with the twin (`markHref()`) and sums clicks by the tab frame it opens; `total` holds every click, the read's "other" (past 200 elements) and addresses that open no tab (not drawn) included.
- The canvas core's `note(id, { label, weight })` (`pg_graph_canvas.js`) puts the words and width on a drawn arrow and keeps them when the arrow is routed again; null takes them away.

## Which tests?
- `test_proto_hotspots_visitor_edges`, `test_proto_hotspots_view_visitors_lens`; `tests/prototype_visitors_test.php` (the fold a page, a hidden page left out, who is offered it).

Related: docs/memory/designer/prototype-status-lens.md, docs/memory/visitors/page-clicks-designer-layer.md, docs/memory/visitors/page-clicks-scope.md
