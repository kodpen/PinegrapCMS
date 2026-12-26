---
name: canvas-3d-drawings-assistant
description: Plan canvas-3d-drawings: what an assistant reads, calls and is told so that it draws well within its eight model calls, and what the trial with the model behind Pinegrap AI showed
---

## What did the trial show? (2026-12-24)
- The model behind Pinegrap AI answered seven requests in Turkish, one run each, on the drawing service itself, given the guide, the list of things and the recipes of the two nearest examples; nothing was mended by hand: a wide cover (title left), a dark cover (title right), a tall story, a square sale picture with a tag for the discount, a cut-out of two tools (twice), an armchair to be turned.
- All seven ended in a drawing: 32 to 60 seconds, one to three drafts before the full size, 2,300 to 4,300 tokens written, at most 2,400 in one reply.
- Owner, who saw every one: "gayet yeterli" (`workflow/decisions-made-product-336.md`).
- Five recipes were refused, each time for a mark of the list (`~`, `*`) taken for a part of the thing's name. The list now has the marks behind the size.
- A thing built from shapes came out weak without the guide's part `shapes`, well with it.
- Once it said that both sides were empty where the answer's `free` said 5 %.
- Three of the five requests for a picture had no word of 3D in them, only "görsel" and "çiz".

## How does a drawing fit into one request?
- A request has 8 model calls (`WS_AI_MAX_STEPS`); tools called in one reply count as one. Reading 1, drafts 3, placing 1, the answer 1: two are left for a refused recipe. So the tools are offered by the request's words, without `load_tools`, and the guide comes in one answer.
- `read_3d_guide` gives `start`, `things`, `shapes` and the recipes of the two nearest examples as one text, 16,000 to 18,000 characters, about 5,000 tokens, read once a request. `ws_ai_tool_message()` cuts every answer at 12,000: it learns a limit of the tool's own, 20,000 for this one.
- Nearest: the most words in common between the request and an example's `request` (both languages) and `shows`, compared by their first five letters without accents, since Turkish words end differently; when equal, the catalogue's order.
- `ws_ai_step_room()` gives a step with `draw_3d` 8,000 tokens, as one with `draw_canvas`: a thing of many shapes is long, and a recipe cut off is refused.
- `ws_ai_holds_answer()` learns `draw_3d`: after its error the answer of the same reply is held back, so none tells of a drawing that is not there.

## Who sets the format?
- The board, not the model, which chose it by the request's words in the trial. `draw_3d` has `as`: `ground`, the whole board (the software writes `size`, the board's shape with a long side of 1600, whatever the recipe says), or `thing`, a cut-out (see-through ground, 1200 x 1200 unless the recipe has a size).

## What is an assistant told? (`draw_3d`'s own description, so only while 3D is offered)
- 3D for things, scenes and covers; the flat tools for charts, diagrams, layouts and icons of one colour.
- Look at a draft before placing it, and mend it at most twice.
- Words, prices and numbers are text layers, never asked of the drawing. The face they go on is `blank`; the free side is the side where the board's words stand.
- What it says of free room comes from `free` and `write`, never from what it meant to draw.

Related: docs/memory/plans/canvas-3d-drawings-steps-2.md, docs/memory/plans/canvas-3d-drawings-answers.md, docs/memory/workspace/assistant-canvas-photos.md
