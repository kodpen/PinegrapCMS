---
name: claude-talk-canvas
description: Claude and the Artifact Canvas in a talk: what failed on the dev site on 2026-12-18, the request's own routes decided for a design and for the open canvas, the wider operations after it
---

## What failed, and why?
- Tried on the dev site on 2026-12-18 with the live routine: a design asked in the Artifact Canvas's Assistant tab, a product picture asked on a product's edit screen, a price list as a PDF asked on the Products list. None drew anything.
- The open canvas: the brief tells Claude "You cannot change this open canvas from here" (`ws_talk_canvas_parts()`), so it answered with a table of layers to add by hand. Only Pinegrap AI has `change_canvas` (`assistant-talk-canvas.md`).
- A design in a talk: asked for a canvas, Claude called `POST /workspace/channels/{id}/canvases` with the talk's channel and got 403 "You cannot post in that channel.": a talk is written in by its one person (`ws_can_post_channel()`, `ws_talk_can_post()`). It then sent the person to the key's permissions, a false lead: no setting changes it.
- Its picture route (`assistant-picture-card.md`) works in a talk but was not chosen for words that say "canvas" or "design".
- Asked for "the products on this screen", it took the first eight of the API's product list, not the screen's rows.

## What is decided?
- Architect (2026-12-18, agent channel message 3661), under the owner's decision of 2026-12-14 that both first assistants have the Artifact Canvas (`workflow/decisions-made-product-234.md`):
- Claude gets the request's own routes, after the pattern of `ws_api_claude_picture()` (Claude's key or the asker's own session; a request that is not a talk's answers 409). The channel routes stay shut for a talk's channel: nothing but a request of that talk reaches it.
- A design in a talk: draw, read and edit through Pinegrap AI's runner `ws_canvas_ai_tool_run()`, so the same limits, the same reach (`ws_canvas_ai_target()`) and the same card (`ws_talk_design_kept()`, `assistant-design-card.md`): Open, Download (PNG, PDF, .pptx, MP4), Send to channel.
- The open canvas: the operations go through `ws_talk_canvas_tool_run()`: the same check, at most 20 a call and 60 an answer, kept in the work file and run by the canvas as Pinegrap AI's are (`ui/image-editor-assistant-steps.md`).
- The brief's sentence and the routine's text name them: which route in a talk, which in a channel. A channel canvas route called by Claude with a talk's channel answers with the route to use, not "You cannot post in that channel."

## What comes after it?
- The open canvas's operations are text, rectangle and ellipse only. A second step widens them for both assistants (`ws_talk_canvas_op_fields()`, `M.assistApply()`): the board's size, an svg layer read and cleaned as Import's reader does, a picture from a site file the asker may attach, a line, a corner radius.
- A picture or design put on an existing product by the assistant is step AR5 of the plan assistant-reach; until then it is a card and the person places it.

## Where does it stand?
- Not in the code on 2026-12-18; given out as two steps, one after the other (both touch `assistant_talk_canvas.php`). The first step's PR corrects "Claude has no route for it yet" in `assistant-design-card.md` and the Claude sentence of `assistant-talk-canvas.md`; the second's removes this section. After each lands the three trials are run again on the dev site.

Related: docs/memory/workspace/assistant-design-card.md, docs/memory/workspace/assistant-talk-canvas.md, docs/memory/workspace/assistant-picture-card.md, docs/memory/ui/image-editor-assistant-steps.md
