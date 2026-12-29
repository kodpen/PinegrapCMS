---
name: workspace-flows-assist-3d
description: A flow's assistant job draws in 3D for the designs it makes: read_3d_guide and draw_3d with made, what counts, the full size nobody waits for, what a job is not offered and why
---

## How does a flow's assistant job draw in 3D?
- With the tools of a talk's design (`assistant-design-3d-drawings.md`), offered while `pg_drawing_3d_offered()` and the box's area "Pictures and designs" is Makes: `read_3d_guide`, `draw_3d`, then `draw_canvas` with `drawing` or `edit_canvas` with `drawing3d`, `on` and `redraw`. Code: `includes/workspace/assist_drawing.php`, tests `tests/workspace_assist_drawing_test.php`.
- A design is named by its id in the job (`made`: `m1`), never by a message. `ws_assist_drawing_said()` says the windows' sentences so.
- The tools come by the instruction's words ("3D", "3 boyutlu") or `load_tools`; `draw_3d` and `read_canvas` of a design with a drawing bring the rest.

## What counts?
- The design is the made thing: one of "Made things a run". A draft is none, but none is ordered for a new design once the run is full, and drafts count on the 3D address's day and at most six an answer.
- A spent day or budget orders no draft; a trial orders none and may read the guide.

## What if the full size is not there in time?
- A job waits 40 seconds for it (a talk 15), then keeps the design on the draft. When the design goes on a record, the full size is asked for once more and the design drawn anew first (`ws_assist_drawing_settle()`), so a shop never shows a draft that could have been replaced.
- The document's mark `picture` is `pending` before it is drawn again, or `ws_canvas_draw_now()` leaves the old picture.

## What becomes of a design that is not kept?
- The drawing's own picture file beside it is taken away and the count of placed drawings goes back (`ws_assist_drawing_undo()`).

## Why was every cover on a 3D drawing refused to the Site keeper (#22938)?
- "In the layer with id "l0", type "image" this server cannot draw the picture": the drawing's picture lies beside the design in the report channel's folder, which the keeper may not open, and the readers that draw a design asked `pg_file_refused()`.
- Now `ws_assist_making_files()` (`path`) and `ws_assist_drawing_settle()` ask `ws_assist_made_closed()` for what the job made and for the pictures its design holds. Any other file, one of the keeper's other jobs too, is asked with `pg_file_refused()`. A person's job was never refused: who posts in a channel opens its folder.

## What is a job not offered?
- A loop (`seconds`) and an object that turns (`turning`): they are made over minutes for a page or a canvas somebody has open.
- Where the site cannot draw in 3D, an instruction that names it gets one sentence with the reason in the job's first message (`ws_assist_drawing_closed_line()`), so the answer says it and no flat picture is passed off as one.

## How is it tried on a sandbox?
- `tools/drawing_3d_stand_in.php`, and a PHP with Imagick: without it no design is drawn on the server at all.

Related: docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/workspace/assistant-design-3d-drawings.md, docs/memory/workspace/workspace-flows-assist-picture.md
