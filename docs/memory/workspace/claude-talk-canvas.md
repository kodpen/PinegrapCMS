---
name: claude-talk-canvas
description: Claude and the Artifact Canvas in a talk, tried on the dev site: what failed on 2026-12-18, the wider open-canvas steps that answered the trials, and the free-photo step still left
---

## What failed first, and what answered it?
- Tried on the dev site on 2026-12-18 with the live routine: a design asked in the Artifact Canvas's Assistant tab, a product picture asked on a product's edit screen, a price list as a PDF asked on the Products list. None drew anything: Claude had no route for a design in a talk and none for the open canvas.
- Architect (2026-12-18, agent channel message 3661), under the owner's decision of 2026-12-14 that both first assistants have the Artifact Canvas (`workflow/decisions-made-product-234.md`): Claude gets the request's own routes; the channel routes stay shut for a talk's channel. Built in #16419: `assistant-claude-canvas-routes.md`.

## What did the trials show after #16419?
- Run again the same day on the dev site (1280 wide, dark), all three drew.
- Faults seen: "a green circle" came as a ring (Fill: None) with unreadable white text on it; a text meant for the circle's centre stood half outside it; a style step on an svg layer was listed as applied but changed nothing (#16473); a call of 20 steps past the answer's 60 was cut to 9 and answered 200.

## What did the widening step change?
- Architect (2026-12-18, agent channel message 3727), for both assistants. The steps now: the board's size, an svg layer, a picture of Files, a line, a corner radius, a shape's stroke (`assistant-talk-canvas.md`, `ui/image-editor-assistant-steps.md`).
- A shape added with `color` comes filled; `fill: "none"` keeps it an outline. The outline tells an unfilled shape's fill as `none`.
- An added text with `w` is a box of that width: the canvas wraps its lines between words to fit and places it by `align` inside the box. Without `w`, as before.
- The work file's `canvas_asked` keeps each layer's kind (`kinds`); a style field the kind does not show (a colour on an svg or a picture) or a text step on a non-text layer is refused with the call (#16473). The canvas also refuses such a step ("nofit", row "Not done: Logo does not take this change.").
- A call that does not fit the answer's 60 steps is refused whole, saying how many still fit.
- Claude is told its own routes: the brief lists the steps without naming change_canvas, and a 409 conflict of the design route says to read again with `POST /workspace/claude/requests/{id}/canvas` (action read) instead of read_canvas.
- `GET /workspace/messages/{id}/canvas` on a talk's message, called by Claude with an open request there, answers 409 `talk` as the edit does. With no open request it is still the route's own answer.
- Through an OAuth connection another person's request answers 404 on both canvas routes before its closed state is told (it answered 409 `closed` first).

## Fullscreen scroll: seen?
- Not reproduced on the sandbox (1280 x 720 and 1440 x 900): with the canvas filling the window, keyboard Home/End on the talk's lines and a scripted `scrollIntoView` moved only the talk's own list. Headless Chromium refuses the Fullscreen API, so the browser's real full screen stays untried; nothing was changed for it.

## What is left?
- Free photos for both assistants (plan `canvas-photo-panel.md`, "What do the assistants get?"): an add step by source + id checked with `ws_canvas_photo_find()`, Pinegrap AI's photo search tool over `ws_canvas_photo_search_read()`, and Claude's search through its route. Not in this step; `canvas_photos.php` is only called, never edited.
- The screen block's `Sort:` and page are their own step (`assistant-screen-block.md`). A picture put on an existing product stays AR5 (plan assistant-reach).
- After these land the three trials are run again on the dev site.

Related: docs/memory/workspace/assistant-claude-canvas-routes.md, docs/memory/workspace/assistant-talk-canvas.md, docs/memory/workspace/assistant-screen-block.md, docs/memory/ui/image-editor-assistant-steps.md
