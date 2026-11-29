---
name: prototype-features-steps-2
description: Plan prototype-features, PF3 and PF4: the Status lens, its pills, filter and the read prototype_status; flows made in the Flows tab and kept in the tab layout; where each breaks, the tests
---

## Where is the plan?
- `prototype-features.md`. `PH` is `assets/js/pg_proto_hotspots.js`.

## PF3: how is the screen put together? (board F3)
- "View" gains the choice "Show on pages": "Nothing", "Status", "Visitors" (PF6). With a lens on the button reads "View · Status".
- Status: a page frame's top edge and a pill in its head say "Live", "Draft", "Changed" (live, with a newer draft) or "Scheduled". Where a share link asks for approval a second mark says "Approved", "Changes requested" or "Waiting". A bubble carries the open comments' number; both on the head's second row.
- Over the map's top left a row of filter chips, only those with pages: "All · 37", "Draft · 12", "Changed · 4", "Waiting · 3", "Changes requested · 1", "Approved · 9". A press dims the other frames; a second clears it.
- The legend card lists the status colours while the lens is on. Far away a pill is a dot of its colour.

## PF3: where, how it breaks, which test?
- The publish state is in the tab: `page_draft`, `page_publish_at` (`_pgScheduleAhead()`), a draft version (`_pgVersionDraft()`). New pure `PH.statusOf(page)`.
- Review state: new read-only designer sub-action `prototype_status` (`includes/panel/designer.php`, roles 0 and 1 as `prototype_links`), in a new `includes/fn/prototype_status.php`: over the design's links that ask approval and are neither revoked nor expired, a page's state from `pg_proto_review_page_states()`; the newest verdict wins.
- Comment numbers come from the comments part (`style_designer_comments.js`, `S.pages[].open`). The lens is kept in `pg_proto_lens`, this browser; the filter is not kept.
- Breaks: a content-level operator (publish state only, no read); a draft changed after its approval (the fingerprint rules of `designer/prototype-approval-fingerprints.md` decide); an unsaved tab ("Draft", no review).
- Red first: `test_proto_hotspots_status_of`; new `tests/prototype_status_test.php` for the fold a page.

## PF4: how is the screen put together? (board F4)
- The side panel's third tab, "Flows". Empty: "No flows yet.", the line "A flow is a path through the pages, with a name and a link of its own." and the button "New flow".
- The list: a row a flow with its name, "5 pages", the icon buttons "Play" and "Share" and a menu "Rename", "Duplicate", "Delete".
- Making or changing one: the field "Name", the line "Click the pages in order.", then each press on a frame adds it as the next page: a numbered badge on the frame and the path drawn thick between them. The panel lists the pages: number, name, the field "Note for the viewer", a remove button; rows are dragged into order. "Done" closes it.
- An unsaved tab cannot be added; its tip says "Save the page to add it to a flow."

## PF4: where, how it breaks, which test?
- Kept on the design in `style.style_tab_layout` as an optional `flows` beside `proto`: id `f<n>`, name (60 characters), pages `{p: <page id>, note}`; at most 20 flows, 30 pages each, a note plain text of 280 characters.
- Two normalisers in lockstep: `pg_designer_tab_layout_normalize()` (new `pg_designer_tab_layout_flows()`: a page not of the design is dropped) and a twin `PH.flows()`. Saved by `_pgTabsLayoutSave()`, only for `_pgTabLayoutEditable()`; others only read.
- The path uses the core's extra edges as Suggest targets' dashed arrows do; the badge through `adapter.placed()`.
- Breaks: a deleted page (its row goes at the next save; a flow may stand empty: "No pages yet."); two editors (the last save wins, as for the tab order); a design copied or exported (whatever happens to `proto` there happens to `flows`: the PR says what).
- Red first: `tests/designer_tab_layout_test.php` (bounds, a foreign page, a bad id), parity in `tests/proto_hotspots_test.php`.

Related: docs/memory/plans/prototype-features.md, docs/memory/designer/designer-tab-groups.md
