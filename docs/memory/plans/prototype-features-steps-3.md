---
name: prototype-features-steps-3
description: Plan prototype-features, PF5 and PF6: a flow played in the viewer and shared by an address with its id; the Visitors lens with views a page and clicks a link; where each breaks, the tests
---

## Where is the plan?
- `prototype-features.md`. `SD` is `assets/js/style_designer.src.js`, `PH` `assets/js/pg_proto_hotspots.js`.

## PF5: how is the screen put together? (board F5)
- The viewer's page list opens with the group "Flows" above the pages.
- Playing a flow, the bar's select shows its name, then "Page 2 of 5"; previous and next walk the flow. A strip under the bar carries the page's note, headed "Note". The quiet button "Leave the flow" goes back to all pages.
- On a page outside the flow the bar says "Off the path" with "Back to page 2".
- The "Share prototype" dialog gains, above the links, the select "Links open" with "The start page" and the flows; "Show address" and "Copy address" then give the address with that flow. A flow's "Share" in the Flows tab opens the dialog with it chosen; its "Play" opens the viewer on it.

## PF5: where, how it breaks, which test?
- The viewer reads `?flow=<id>` beside `?page=` (`prototype.php` 650): an id not shaped `f<n>` or unknown is ignored and the viewer opens as without it.
- New pure `pg_proto_flow_pick($layout, $id, $pages)` in `includes/fn/prototype.php`: the flow's pages that are in `pg_proto_page_set()`, in order; `pg_proto_shell_html()` draws the bar, the note (escaped plain text) and the list from it.
- A link's first page with a flow is the flow's first playable page (`pg_proto_link_start()`, `includes/fn/prototype_links.php` 526). `flow` alone still counts a use; `page` named does not, as today (`pg_proto_link_counts_use()`).
- The frame's signature, the token's redaction, comments and approval are untouched: they are a page's. The dialog only appends `&flow=` to the address it shows (SD 91222); a release bundle's link offers no flows.
- Breaks: a flow none of whose pages is a draft any more ("This flow has no page to show." in the list, not offered); a password link (the form keeps `flow`); a flow deleted after its address was sent (opens as without it).
- Red first: `tests/prototype_viewer_test.php` (`pg_proto_flow_pick()`, the bar with a flow), `tests/prototype_links_test.php` (the start and the use count with `flow`).

## PF6: how is the screen put together? (board F6)
- Lens "Visitors": under a live page's name "1,240 views" and a thin bar measured against the most viewed page; a page not live says "Not live yet". The legend card says "Last 30 days".
- The selected page's arrows carry their clicks ("214 clicks") and are drawn thicker by their share of that page's clicks.
- With "Clicks and scrolling" off the views still show, and the legend card adds "Turn on Clicks and scrolling to see which links visitors press." with the link "Open Features" for whoever may turn it on.
- Without a visit the legend card says "No visits in the last 30 days."; no live page: "No live pages yet."

## PF6: where, how it breaks, which test?
- New read-only designer sub-action `prototype_visitors`, in a new `includes/fn/prototype_visitors.php`: views a page of the design over `pg_page_clicks_designer_window()` from the visitor rollup (`visitor_content_hourly`, behind `pg_visitor_rollup_ready()`), for whoever may read `page_clicks`; a hidden page is left out.
- The selected page's clicks come from today's `page_clicks` read (`pg_page_clicks_page()`: elements with url, label, clicks). New pure `PH.visitorEdges()` resolves each element's address with the twin and sums clicks by the frame it opens.
- Breaks: an element whose address opens no tab (not drawn); more than 200 elements (the read's "other"); the rollup not ready (the lens is not offered); a page live under a new name (views go by page id).
- Red first: `test_proto_hotspots_visitor_edges`; new `tests/prototype_visitors_test.php` (the fold a page, a hidden page left out).

Related: docs/memory/plans/prototype-features.md, docs/memory/designer/designer-prototype-share-links.md
