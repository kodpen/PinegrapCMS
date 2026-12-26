---
name: assistant-design-3d-drawings
description: 3D drawings on the canvases of a talk and a channel: draw_canvas with drawing, edit_canvas with drawing3d, on and redraw, what a person set by hand, limits, pixels as files
---

## What can a person ask? (#20897)
- In their talk with Pinegrap AI or Claude, and in a channel of Pinegrap AI or a model assistant: "a 3D cover with a shoe, the price on its tag"; later "make the tag green and turn it a little". The title stays a text layer, the price stays on the tag.
- Not on a task or in a note (`ws_assistant_window_kinds()`). In the Studio a draft goes under the words of `draw_picture` (`designer/assistant-draw-picture.md`). Claude in a channel draws over `POST /workspace/channels/{id}/canvases`, which has no 3D yet (plan `canvas-3d-drawings`, TH7b).

## Where is the code?
- `includes/workspace/canvas_ai_design3d.php`, loaded only where 3D is offered or a canvas holds a drawing. Checks, limits and sentences are the open canvas's (`canvas_ai_drawing3d.php`); `ws_canvas_design3d_said()` puts edit_canvas in place of change_canvas.
- `ws_canvas_edit_apply()` takes `$drawings` (`ws_canvas_design3d_known()`); without it `redraw`, type `drawing3d` and `on` are unknown, as on the API's canvas edit.

## How is a new one drawn?
- `draw_3d` without `message_id` keeps the recipe's size and answers `board`; `draw_canvas` with `drawing` takes that shape, the svg over it (`layers` words when left out) and `operations` run on it at once.
- An svg whose first shape is one opaque rectangle over the whole board is refused: it would hide the drawing.
- The words of a request may call for the 3D tools alone ("kapak"): `draw_3d` loads the canvas tools for the next step, and `read_canvas` of a canvas with a drawing loads the 3D tools.

## How is one changed?
- `read_canvas`, `read_3d_guide` and `draw_3d` with `message_id` and the layer, `edit_canvas` with `{"op":"redraw","layer","drawing"}`: one version. Box, looks, name and alt text stay; words with `on` follow (`ws_canvas_attach_keep()`).
- `redraw` takes only a draft made from the layer as it is now: the draft keeps `sum`, a hash of the recipe and of `change`. So nothing a person changed in the panel is lost; a change not drawn yet goes into the draft.
- Refused: another shape, a locked or missing layer, a layer that is no drawing, a stale version.
- Of a loop the movements stay, its clip and layer go unless `seconds` orders it again (`assistant-3d-loops.md`); the views of a turning object stay while the thing has the same shape and colours.

## What is told of a drawing?
- `read_canvas`, `GET /workspace/messages/{id}/canvas` and the open canvas's outline: at most 12 things with their boxes, how many places for words, the sides at least 20 % free; never the recipe. Under 800 characters.

## Where do the pixels come from?
- While an edit is checked the layer's address is `drawing3d:<draft>`. Then the full size is waited for 15 seconds and kept as one file beside the canvas; not there in time, or the day's full sizes used up: the draft with `want`, settled later.
- The version is asked again before a file is made; two redraws at once: one is told that the canvas changed.
- At most 6 drafts and 3 placed or redrawn an answer, counted under the work file's lock (`placed3d`).

- The server draws such a canvas since `alt` is a field its renderer knows (`pg_image_draw_picture_fields()`); before, every canvas with a 3D drawing waited for a browser.

## What does it cost?
- Measured on a sandbox: a request's tools 149.88 MB against 149.85 before while 3D is not offered, 150.20 MB while it is.

Tests: `tests/canvas_ai_design3d_test.php`.

Related: docs/memory/workspace/assistant-canvas-3d-drawings.md, docs/memory/workspace/assistant-claude-3d-drawings.md, docs/memory/workspace/agent-canvas-assistants.md, docs/memory/ui/image-editor-drawing-3d-words.md
