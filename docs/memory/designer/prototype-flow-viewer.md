---
name: prototype-flow-viewer
description: A flow played in the prototype viewer (?flow=f<n>): the bar, the note, off the path, the share link's start and use count, "Links open", Play and Share in the Flows tab.
module: prototype
---

## What does the viewer do with a flow?
- `prototype.php` reads `?flow=<id>` beside `?page=` (`pg_proto_flow_id()`): an id not shaped `f<n>`, or not among the design's flows, is ignored and the viewer opens as without it. The flows come from `style.style_tab_layout` (`pg_proto_design_flows()`), held to the viewer's page set (drafts) by `pg_designer_tab_layout_flows()`: a step that is no draft is dropped.
- The bar's page list opens with the group "Flows" above "Pages". A flow with no page left is listed disabled with "This flow has no page to show."; an unnamed one as "Untitled flow". Choosing a page from "Pages" leaves the flow.
- Playing a flow (`pg_proto_shell_html()` keys `flows`, `flow`, `flow_step`): the count reads "Page 2 of 5", previous and next walk the flow's steps, and "Leave the flow" opens the page on screen without it.

## Where is the step's note shown?
- In a strip under the bar headed "Note" (`#pg-proto-note`, `role="note"`), the note's line breaks kept; only on a step of the flow with a note.

## What happens when a click leaves the flow's path?
- The page reached is not a step: the bar shows the badge "Off the path" and "Back to page N", N being the step the click came from; previous and next walk on from that step.
- The step travels in the frame's own clicks only: the shell's JS `viewer` address carries `flow=f<n>&step=N` (`pg_proto_flow_base()`, `step` only above 1). A frame link opened in a new tab drops the flow.

## Where does a share link with a flow start, and is it a use?
- `?link=<token>&flow=f<n>` with no `page` opens at the flow's first step (`pg_proto_link_start()`, fourth argument), not the link's start page; a `page` named still wins.
- A request naming only the flow counts a use as the bare link does; one naming a page never counts. The password form and the team sign-in keep the flow in the address. A bundle link offers no flows.

## How is a flow shared and played from the designer?
- "Share prototype" has the select "Links open" above the links: "The start page" or a flow with a step among the link's pages (hidden without one). "Copy address", "Show address" and a new link's box then give the address with `&flow=f<n>`; a change clears the addresses shown.
- Each row of the Prototype view's "Flows" tab has "Play the flow" (the viewer on its first saved draft step, new tab) and "Share the flow" (the dialog with it chosen), then its menu; both disabled while no step is a saved draft. Play shows when the viewer can open; Share when the operator may share (`_pgPrototypeShareReady()`).

Related: docs/memory/designer/prototype-flows.md, docs/memory/designer/designer-prototype-viewer.md, docs/memory/designer/designer-prototype-share-links.md (PR #12648)
