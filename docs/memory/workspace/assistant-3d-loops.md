---
name: assistant-3d-loops
description: An assistant makes a 3D drawing move: seconds of draw_3d, the way address of a talk's pieces, what lands on the open canvas and on a talk's design, where no loop can be made, a redraw
---

## What can a person ask? (#21159)
- "A 3D cover with a cup that floats up and down", of Pinegrap AI or Claude, on the open Artifact Canvas or for a design of their talk. The assistant orders the loop only when asked for something that moves. No sound.
- Not in a channel: its canvas has no Files.

## How is a loop ordered?
- `seconds` (2 to 8) of `draw_3d`, a field of Claude's `3d-drafts` route too; the recipe gives a thing a `move`. `includes/workspace/canvas_ai_loop3d.php`, loaded where it is used: `ws_canvas_loop3d_draw()` stands around `ws_canvas_ai_drawing_draw()` and notes `seconds` on the draft in the work file. A changed draft keeps it.
- Refused before a draft is spent: a canvas without Files (the assistant says so in a sentence and promises nothing), a length out of reach, nothing that moves, the day's long drawings used up.
- The draft's field gets `loop` { `seconds`, `of`, `want`: `new-…` }; the loop itself is ordered once the drawing is placed.

## Which canvas has Files?
- The open one says it itself: `files` of its outline, from `Editor.drawing3dLoopKeeps()` (an open file, or the folder of a new canvas). The panel's "Make the loop" asks the same. A design of a talk always can.
- Before, the button was enabled on a Workspace canvas: the loop was made for minutes, then "Invalid request."

## What happens on the open canvas?
- The browser orders, waits and lays it, as for a person (`ui/image-editor-drawing-3d-loop.md`).

## What happens on a design of a talk?
- `ws_canvas_loop3d_order()` orders it as the design is kept, so the version holds the loop's id; `ws_canvas_loop3d_wait()` adds a piece of kind `loop`, way `address`.
- `ws_canvas_loop3d_run()` asks every 3 seconds, every 10 after a minute, carried by the talk's poll and the hourly job. The work list counts: "Making the loop: picture 12 of 96".
- Done: the file beside the design (an MP4; without a ground the WebP and its still) and the locked layer over the drawing (`pg_drawing_3d_loop_lay()`, twin of `M.drawing3dLoopSync()`, held by a test). A new version, over the one just read; another save meanwhile is read again.
- The design open in the canvas asks after the loop itself: the server leaves it to that canvas until 60 seconds after its last question (`{id}-watched`), so no version is made behind the person's back.
- The drawing changed or gone: stopped at the address, "The loop was stopped: its drawing was changed or taken away." Refused, used up, or not kept after five tries: `want` goes and the row says so.

## What does a redraw do?
- With `seconds` the drawing is to move again; without, its movements stay, the clip goes and the assistant is told so. Movements chosen by hand are in the recipe an assistant reads.
- On the open canvas a redraw is `remove` and `add`: `M.assistSwaps()` makes the two, and what stands between them, one undo step. Before, one Undo left the canvas without any drawing.

## What else did a wait of minutes need?
- A talk that only waits for pieces is `resting`: it is read on, and the person may write. Before, the box offered Stop until the piece was done.
- An outline tells `loop`: awaited, on the canvas, or made (finished, not shown there); the design's card offers "Video (MP4)" for a loop.

Tests: `tests/canvas_ai_loop3d_test.php`.

Related: docs/memory/ui/image-editor-drawing-3d-loop.md, docs/memory/workspace/assistant-background-pieces.md, docs/memory/workspace/assistant-design-3d-drawings.md
