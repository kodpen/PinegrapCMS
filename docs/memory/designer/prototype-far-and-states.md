---
name: prototype-far-and-states
description: The Prototype view far away (names at 12 px, pgc-far), the folded e-mail band, the legend card and the four states (reading, failed, one page, viewing only); PM5
---

## How do the e-mail pages stand?
- `layout()` with `opts.emails` (the label) takes the pages marked e-mail out of their bands into the last band, "E-mail pages · N"; the start page stays where it is. Without `opts.emails` nothing changes.
- Folded (unless `opts.emailsOpen`): no frame is laid. The band holds one row (`e:emails`, a frame wide, a chip high); the frames are marked `folded` at that row, a saved place of theirs ignored; the heading carries `action: 'show'`; the answer's `emails` is `{ open, ids, place }`.
- `withoutFolded(laid)` leaves the folded frames, their arrows and the chips only they lead to out. The view draws that, then `withoutShared()` when Shared parts is off; problems and the "N pages · N links" count are read on the whole layout.
- View › "E-mail pages" (`pg_proto_emails` = '1', this browser) or the heading's "Show" opens it, keeping the view. A search hit, a picked link or a problem row inside the folded band opens it first (`_sdProtoShowFrame()`); search runs over `_sdProto.searchable`, which keeps the folded frames.

## What is new in the graph canvas core?
- `viewport()` writes `--pgc-zoom` on the viewport on every apply and sets `pgc-far` below `host.far` (adapter `far`; never without it). The view passes 0.35; Flows passes none.
- A heading of `groups()` may carry `action: { label, run }`: a `pgc-group-action` button after its label, its press the canvas never takes. With one, the holder is no longer `aria-hidden`; labels and rules are.

## How are names readable far away?
- Under `.sd-proto .pgc-far` a frame's head is hidden (its place kept) and `.sd-proto-farname` stands under the picture at `calc(12px / var(--pgc-zoom))`, cut with an ellipsis at the frame's width; broken and without-a-target counts are dots. Headings, Show and the e-mail chips keep a screen size the same way.
- Below 15% the view sets `sd-proto-farthest` (in its zoom label setter): only the start (`sd-proto-is-start`), the selected (`sd-proto-focused`) and the hovered frame show their name, and no picture lives (prototype-pictures-alive.md).

## What are the legend and the states?
- Legend: a card over the stage's bottom left, outside the zoom, rows Page, Shared part, Link, Broken link, Link without a target, Start; its × and View › "Map legend" (`pg_proto_legend` = '0' closed; shown until first closed). "Legend" was not used: its Turkish is a form's "Başlık". The shortest path's bar moved to the foot's middle so it never lies over it.
- Reading: `_sdProtoState('reading')`, skeleton frames under a `role="status"` line. Failed: an alert with the server's words or "The links could not be read." and "Read again" (`_sdProtoLoad()`, as More › Read the links again).
- While reading or failed the bar's Problems button is disabled, plain "Problems" with an hourglass, its list closed; the next drawing marks it (#13130: it said "No problems" with a green tick over a failed read).
- One page: "Add the next page" with "New page" (`_sdSketchNewPage()`) and "Sketch a page" (the Sketch switch); not for a content-level operator or view mode.
- Viewing only: the strip "Viewing only: links cannot be changed here." under the bar while the active tab is locked or the design is open in view mode; Sketch, New page, Tidy up and the one-page card are not offered then, Play and Share stay (`_sdProtoViewOnlyMark()`). `_collabSetMode()` calls it while the view is open, so a takeover or a freed lock shows at once (#13130).

## Which tests?
- `test_proto_hotspots_email_band`, `test_proto_hotspots_view_far_away_and_states`, `test_graph_canvas_far_and_heading_action`.

Related: docs/memory/designer/prototype-arrangement.md, docs/memory/designer/prototype-view-rules.md, docs/memory/designer/prototype-screen.md
