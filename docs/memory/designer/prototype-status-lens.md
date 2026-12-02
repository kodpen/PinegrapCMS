---
name: prototype-status-lens
description: The Prototype view's Status lens (PF3): View › Show on pages, a page's pill and top edge, the review mark and comments bubble, the filter chips, the read prototype_status
module: prototype_status
---

## What does View › "Show on pages" offer?
- A title and rows one of N (`menuitemradio`, a tick) after "Arrange by": "Nothing", "Status" and "Visitors" (`prototype-visitors-lens.md`). Kept in this browser (`pg_proto_lens`); the filter is not kept.
- With a lens on the button reads "View · Status" (`_sdT('View · {var:1}', …)`) in the accent (`.sd-proto-lens-on`).

## What does a page frame show?
- Its status colour as the top edge (an inset shadow, `--sd-st`) and in the head's second row a pill: "Live", "Draft", "Changed" (live, with a new version) or "Scheduled" (a draft whose publish time is ahead). An unsaved tab is "Draft" with no review mark. Shared parts and sketch pages carry none.
- `PH.statusOf({ saved, draft, scheduled, changed })` decides it, pure; the view reads the tab (`page_draft`, `_pgScheduleAhead(page_publish_at)`, `_pgVersionOf()` role 'live').
- Then the review mark: "Approved", "Changes requested" or "Waiting", and the bubble of open comments (`.sd-proto-cmb`). A live page with a new version shows its version's draft mark and comments.
- The head keeps its 44 px (`FRAME.head`): the two rows share it, so no port or picture moves. Far away the pill is a dot of its colour before the name.
- The edge is an inset box-shadow on a rule more specific than the search hit's and the path's rings (`.sd-proto-found`, `-found-on`, `-path-on`, `-path-none`): each ring is drawn again beside the edge. Before #12939 the lens hid them, so Ctrl+F showed no hit.

## Where do the review marks come from?
- `prototype_status` (designer sub-action, `includes/fn/prototype_status.php`), roles 0 and 1, as the Share prototype dialog; not in the content-level allow-list. The view asks only when `_pgPrototypeShareReady()`: a content-level operator sees the publish state only.
- `pg_proto_status_links()`: links asking approval, neither revoked nor expired. `pg_proto_status_fold()`: per page a link shows (`pg_proto_review_pages_shown()`), the newest verdict of those links wins (`pg_proto_verdict_is_newer()`); a verdict sealed to an older draft and a page with no verdict read "waiting". A page no counted link shows has no mark.
- Read again on each read of the links (`_sdProtoLoad()`) and when the lens is turned on; a site without the stores answers no marks.

## Where do the comment numbers come from?
- The comments part (`style_designer_comments.js`) hands `_sdProtoCommentsMark(open, unread, pages)` its open threads by page id; the lens repaints on each.

## How do the filter chips work?
- Over the map's top left (`.sd-proto-filter`, a toolbar "Filter by status"): "All · N", then only those with pages, in the board's order: Draft, Changed, Waiting, Changes requested, Approved (`PH.statusChips()`; "Live" and "Scheduled" have none, as drawn). A press dims the other frames (`.sd-proto-dim`, `PH.statusMatch()`); a second or "All" clears it. Counts are over the whole layout, folded pages included.
- Zoomed "All" and "Unfold all" stack under it (CSS sibling rules).

## What about the legend?
- While the lens is on the card lists Live, Draft, Changed, Scheduled with their dots (`.sd-proto-legend-status`).

## Which tests?
- `test_proto_hotspots_status_of`, `test_proto_hotspots_view_status_lens`; `tests/prototype_status_test.php` (the fold a page, the links that count).

Related: docs/memory/designer/prototype-approval-fingerprints.md, docs/memory/designer/prototype-far-and-states.md
