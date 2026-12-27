---
name: assistant-canvas-3d-drawings
description: Pinegrap AI draws in 3D on the open Artifact Canvas: read_3d_guide, draw_3d, the add drawing3d of change_canvas, words on a thing (on), names d1 d2, the limits, what is told where 3D is off
---

## What can a person ask? (#20696)
- In the Assistant tab of the Artifact Canvas: "a cover with a coffee cup in 3D, the title on the left". It reads the guide, draws drafts, looks at them and lays the good one on the canvas; the full size follows. "Undo" under the answer takes all of it back.
- Photo > 3D > "Ask the assistant for a scene" opens the tab with "Draw a 3D scene on this canvas:" begun in an empty field (`drawing3dAskScene()`, `begin` of `pgAssistantTalk.mount()`).
- Claude: `assistant-claude-3d-drawings.md`. A talk's design, a channel's canvas: `assistant-design-3d-drawings.md`.

## Where is the code?
- `includes/workspace/canvas_ai_drawing3d.php`, required where it is used: `functions.php` and the Workspace's `bootstrap.php` never load it (`platform/request-memory-limit.md`).
- The tools stand in `ws_ai_tools()` while `ws_canvas_ai_drawing_closed()` is '' (offered, the day's drafts not used up), in the group `drawing3d` by the request's words or when the canvas holds a 3D drawing.
- When and in which order they are used stands in `draw_3d`'s description alone.

## What does draw_3d do?
- `as` ground (the site writes `size`: the board's shape, long side 1600) or thing (see-through, 1200 x 1200 unless the recipe has a size) with `scene`; or `from` (d1, or a layer) with `change`. Always a draft, waited for 10 seconds twice; still running: again with `from` alone. `turning` true, for a cut-out: "Turning object" on its first thing. `seconds`: a loop (`assistant-3d-loops.md`).
- The answer: name, places in percent, `room` (the empty side in the board's pixels, from 20 % free), notes; a refusal's reason word for word.
- Names d1, d2 … stand in the request's work file (`drawings3d`: id, as); the rest is `pg_drawing_3d_kept()`'s. The same recipe keeps its name and counts once.
- The look goes with the next turn (`images_asked` with `drawing3d`); only the last two are sent, beside a request's four pictures. A model that reads no pictures is told that it did not see the draft.

## How does it get onto the canvas?
- `{"op":"add","type":"drawing3d","drawing":"d1","cover":true}`, or x, y, w. The step carries the field `drawing3d`; the browser reads the pixels (`assistDrawing()`) before the answer's steps run and orders the full size after them (`assistDrawn()`).
- `cover` goes under every layer but what already fills the board, never stretched: another shape hangs over the edge. A drawing swapped for a new one is one undo step.
- A text or picture with `on` { `drawing` or `layer`, `item`, `n` } is fitted on the thing. The server refuses a thing without a place in that drawing, and a text of its own that would stand mostly on a thing while a side is free, naming the free room.

## Where do the recipes of the canvas come from?
- `M.assistOutline()` adds `drawings` (layer => scene, items, free, beside; 96 KB together). They are kept in the work file's `canvas_asked`, beside the board's `size`, never in `ai_state`. One past the room is told without its recipe.

## Which limits are there?
- An answer: 6 drafts (a refused recipe is none), 3 placed. A person: 30 orders a minute, one count with the canvas's own.
- `read_3d_guide` answers 20,000 characters (others 12,000), as text; an example that does not fit is left out, the guide never.

## What is told where 3D cannot be drawn?
- No tool is offered. A request that names it ("3D", "üç boyut", "dreidimensional", "render"), or, for a post or a picture, whose site's content rules do, is told the reason: no licence key, switched off, not in the licence, a demonstration site, not asked yet, the day used up with its time.

Tests: `tests/canvas_ai_drawing3d_test.php`.

Related: docs/memory/ui/image-editor-drawing-3d.md, docs/memory/ui/image-editor-drawing-3d-words.md, docs/memory/platform/drawing-3d-client.md, docs/memory/workspace/assistant-canvas-photos.md
