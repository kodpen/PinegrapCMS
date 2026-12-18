---
name: claude-talk-canvas
description: Claude and the Artifact Canvas in a talk, tried on the dev site: what failed on 2026-12-18, what the trials showed once its routes landed, and what the next step and a screen block fix take from them
---

## What failed first, and what answered it?
- Tried on the dev site on 2026-12-18 with the live routine: a design asked in the Artifact Canvas's Assistant tab, a product picture asked on a product's edit screen, a price list as a PDF asked on the Products list. None drew anything: Claude had no route for a design in a talk and none for the open canvas.
- Architect (2026-12-18, agent channel message 3661), under the owner's decision of 2026-12-14 that both first assistants have the Artifact Canvas (`workflow/decisions-made-product-234.md`): Claude gets the request's own routes; the channel routes stay shut for a talk's channel. Built in #16419: `assistant-claude-canvas-routes.md`.

## What did the trials show after #16419?
- Run again the same day on the dev site (1280 wide, dark), the live routine, all three drew.
- Products list: an A4 design card (1240 x 1754) with Open, Download (PNG, PDF) and Send to channel. Edit Product: a 1080 x 1080 card with the product's name, code and price. Nothing was downloaded.
- The open canvas, scope Canvas: three steps applied and listed, the unsaved mark shown, "Undo" took all three back; closed without saving.

## What do the next step's operations take from it?
- Architect (2026-12-18, agent channel message 3727), for both assistants, in the step that widens the open canvas's operations (`ws_talk_canvas_op_fields()`, `ws_talk_canvas_tool()`, `M.assistApply()`):
- A shape added with `color` is filled. Seen: "a green circle" came as a ring (Fill: None) and its white text could not be read, while the answer said a green circle was added. The operation text named only `color` for a shape, `make.shape()` took the Draw tool's unfilled default, and only `fill` filled. The text names `fill` for a shape as well, "none" for an outline.
- An added text takes `w`: with it the text is a box of that width and `align` works inside it; without it as before. Seen: a text meant for the circle's centre stood half outside it, since a text had no width to centre in.
- The step also widens the operations as decided in message 3661: the board's size, an svg layer read and cleaned as Import's reader does, a picture from a site file the asker may attach, a line, a corner radius.
- Seen once, not tried by hand: with the canvas full screen, scrolling an Assistant line into view by script moved the window up and showed the page behind it. The step's worker looks at it on a sandbox.

## What does the screen block take from it?
- Asked for "the first eight products on this screen", Claude again took the first eight of the API's default order, and said so. The routine's text asks for the same filters, sort and page, but the block carries only `Shows:` and `Filters:` (`assistant-screen-block.md`).
- Architect (same message): a list screen's block carries `Sort:` (column and direction) and the page. Where the reading tool cannot read in that order, the answer says which order it used. Its own small step; the worker first reads whether `search_records` and `GET /products` take that order.

## What stays a person's step?
- A picture or design put on an existing product by the assistant is step AR5 of the plan assistant-reach; until then it is a card and the person places it.

## Where does it stand?
- The widening step and the screen block step are not in the code on 2026-12-18. After the widening step lands the three trials are run again on the dev site; its PR removes this section and the section on its operations.

Related: docs/memory/workspace/assistant-claude-canvas-routes.md, docs/memory/workspace/assistant-talk-canvas.md, docs/memory/workspace/assistant-screen-block.md, docs/memory/ui/image-editor-assistant-steps.md
