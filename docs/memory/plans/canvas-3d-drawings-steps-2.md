---
name: canvas-3d-drawings-steps-2
description: TH4 and TH5 of plans/canvas-3d-drawings.md: words and pictures laid on a thing, moved with it and fitted in every language; the tools read_3d_guide and draw_3d of both assistants on the open canvas
---

## What does TH4 build?
- `on` as `-layer.md` says it, in the editor's part and in PHP (`includes/fn/drawing_3d_layer.php`), twins held by one test, as `tests/picture_text_fit_test.php` holds the languages'. PHP needs it for a page's languages and for TH6.
- Where a place is: its percents turned into the canvas by the drawing layer's box, size, turn, mirror and crop. A mirrored drawing mirrors the place, never the words.
- A text is fitted: the wrap that gives the largest letters (`M.languageWrapped()`), in the middle of the place, no larger than a size asked for. A picture stands in it whole.
- A redraw lays each layer with `on` anew or carries it, in the same undo step as the new pixels.
- `M.languageRoom()` and `pg_picture_tr_language_room()` answer the place itself for a text with `on`: a longer translation shrinks on its tag and never runs over the thing.
- In the panel's part "3D drawing" a row button "Write on it" for each thing the answer names a place on (the thing's name first when there are several): a text there, ready for typing, fitted while it is typed.
- Nothing else tells of the tie: the layers list's link mark and Detach are the attachment's.
- Tests: the twins over a turned, mirrored, cropped and stretched drawing; a redraw that moves, turns and drops the thing; a text sized by hand is carried; a longer translation; a copy of both.
- Screen check: a price typed on a tag, then made longer; the drawing moved, its recipe changed, the page in a second language; 1440 and 390 px.

## What does TH5 build?
- For the open canvas (`canvas_asked`): `includes/workspace/canvas_ai_drawing3d.php`, a group `drawing3d` in `ws_ai_tool_groups()` (words: 3d, boyut, render, kapak, cover, illüstr, illustr, ikon, icon, nesne, object, maket, mockup; also a canvas that holds a drawing).
- `read_3d_guide`: the catalogue's `start` and `things`, then the recipes of the examples nearest the request (common words with `request` and `shows`), two at most and only what the 12,000 characters of an answer hold; `part` shapes or movement gives that part, `layer` the recipe of a drawing on this canvas.
- `draw_3d`: `scene`, or `from` (d1, or a layer) with `change`; both a JSON text. Always a draft. The answer: the drawing's name (d1, d2 …), the things' places, the free side, where words fit, `notes`; or the refusal's reason. The look goes to the model by `ws_ai_images_messages()`, the last two alone; a model without sight is told so.
- A scene without `size` gets the board's shape (long side 1600); one with a see-through ground 1200 x 1200.
- `change_canvas` adds type `drawing3d` { `drawing`, `cover` true or x, y, w, h }: the draft laid at once, the full size after. A text or picture takes `on` { `drawing` or `layer`, `item` } in place of x and y. Checks in `ws_talk_canvas_ops_check()`, steps in `M.assistApply()`.
- The words both assistants read (`ws_talk_canvas_ops_text()`): 3D for things, scenes, covers; the flat tools for charts, diagrams, layouts, icons of one colour. Look at the draft before placing it, at most three rounds. Words, prices and numbers are text layers, never asked of the drawing; the face they go on is `blank`; the title goes on the free side.
- Claude: `GET …/requests/{id}/3d-guide`, `POST …/3d-drafts`, `GET …/3d-drafts/{n}/picture`, gated and told as its canvas-photos route.
- The work list: "Drew a 3D draft", "Placed a 3D drawing". Counted per answer: 6 drafts, 3 placed. Each tool and route gets its row in the register (`workspace/pinegrap-ai-parity-register.md`).

Related: docs/memory/plans/canvas-3d-drawings-layer.md, docs/memory/ui/image-editor-attach.md, docs/memory/workspace/assistant-canvas-photos.md
