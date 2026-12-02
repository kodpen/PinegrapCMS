---
name: prototype-flows
description: Flows in the Prototype view's Flows tab: where they are kept, shape and limits, twin normalisers, adding pages, badges and the thick path, who may edit, copy and export.
module: designer
---

## What is a flow?
- A named path through the design's saved pages, each page with a "Note for the viewer". Made in the Prototype view's side panel, third tab "Flows" (`_sdProtoFlowsDraw()`); each row has "Play the flow" and "Share the flow" before its menu (`prototype-flow-viewer.md`).

## Where are flows kept, and in what shape?
- In the design's tab layout (`style.style_tab_layout`, `designer-tab-groups.md`) under an optional `flows` key: `[{id:'f<n>', name, pages:[{p:<page id>, note}]}]`, saved by the tab layout endpoint with the strip's save (`_pgTabFlows`, `_pgTabsLayoutSave()`), not by Save. The key is left out when there are none.
- Limits: at most 20 flows of 30 pages; a name is one line of 60 characters, a note plain text of 280 that keeps its line breaks; a page once a flow; a flow may stand empty ("No pages yet.").
- Twin normalisers, changed together: `pg_designer_tab_layout_flows()` (PHP, `tests/designer_tab_layout_test.php`) and `PGProtoHotspots.flows()` (JS, parity in `tests/proto_hotspots_test.php`).
- PHP's patterns end in `\z` (`$` let an id with a line end through); 14.0 is the page 14 in both (#12939). `flowId()` gives the next free id, `flowPath()` turns a flow into numbered steps and arrows between the frames that are drawn (a folded or missing frame is skipped, its number kept).

## How are pages added?
- "New flow" or a row opens the flow: the field "Name", the line "Click the pages in order.", then each press on a page frame adds the next page (`_sdProtoFlowAdd()` from the canvas adapter's release hook). The select "Add a page" does the same from the keyboard and on a narrow screen.
- An unsaved tab has no page id: a press says "Save the page to add it to a flow.", and its frame carries that as its tip while the flow is open. A page picked from another design counts as unsaved (`_sdProtoFlowHolds()`): the save drops it (#12939). A sketch or shared frame is not a page and adds nothing.
- A step's page name selects its frame; a page in a folded branch of the site map or a hidden e-mail page is drawn first (`_sdProtoShowFrame()`, #12939).
- Steps are reordered by dragging the grip (the row is draggable only from it, so the note's text can be selected) or with Up/Down on the grip; "Done" or Escape on the canvas closes the flow.
- A row cuts a long name with an ellipsis and shows it whole as its tip. More › Duplicate names the copy "<name> (copy)"; a name near its 60 characters gives up its end (an ellipsis) so the copy words stay (#12585).
- The tab sits in the editor's always-dark chrome: a panel `pg-button-ghost` there reads `--sd-text-muted` (`.sd-proto .pg-button-ghost`), as the panel token was dark grey on dark under the panel's light scheme (#12585).

## How is a flow drawn on the canvas?
- Each step's frame gets a numbered badge (`.sd-proto-flow-badge`, a child of the frame node, painted after every draw like the Status lens) and the path is drawn thick through the graph canvas core's `flow(list)`: class `pgc-edge-flow`, drawn whatever the focus, its boxes never dimmed (`tests/graph_canvas_test.php`).

## Who may change flows?
- Whoever may arrange the tabs (`_pgTabLayoutEditable()`) and not in view mode (`_collab.mayEdit`); others see the flows read-only. The server normalises the layout on editor load with the pages the operator sees, so a content-level operator gets flows without hidden pages.

## What happens on a deleted page, two editors, copy or export?
- A deleted page drops out of the flow when it is read and goes from the stored layout with the next save.
- Two editors: the last save of the tab layout wins.
- Duplicate of a design (`duplicate_style.php`) does not copy `style_tab_layout`, and an exported design does not carry it, so flows (like frame places) stay with the original design.
