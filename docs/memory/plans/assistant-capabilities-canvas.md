---
name: assistant-capabilities-canvas
description: Plan assistant-capabilities, steps AC4 and AC5 in detail: the Artifact Canvas's Assistant tab, the scope Selection or Canvas, what a request is told, steps applied as undo steps
priority: 6
---

## AC4: where is the tab?
- `canvas.html`, board B (`assistant-talk-drawing.md`). The canvas's right panel (`aside.pgie-panel`, 304 px, `pg_image_editor.js`'s `renderPanel()`; `ui/image-editor-overview.md`) gets a tab holder at its top: "Layers" and "Assistant". "Layers" holds what the panel holds today, unchanged.
- First act of the step: hold board B against the canvas as it runs. The board was drawn from an earlier drawing, not from the screen; tell the architect what differs before building, and build on the screen as it is.
- "Assistant" holds the person's talk drawn by `pgAssistantTalk.mount()` (AT4) in the panel's width: Context row, talk, writing box with the ring and the hint line. Lines asked elsewhere are folded rows; the place of a line asked here is "Artifact Canvas · file name".
- Above the writing box a segment "Selection" | "Canvas" and a target line: "3 layers chosen" or the canvas's name. "Selection" is offered only while something is chosen.
- On a phone the panel is a sheet today; the tab holder stands in the sheet.
- Not drawn where the canvas opens for somebody without the right (AT10): the tab stays, a note stands in place of the box.

## AC4: what is a request told?
- A data block `canvas`: the file's name and size, the scenes, and an outline of the layers in scope (id, kind, name, box, text cut to 200 characters, fill), at most 200 layers; over it the outline says how many were left out. Never the picture's bytes.
- The outline is built in the browser from the open document and checked on the server for size and shape before it joins the brief; it is data, never an instruction.

## AC5: how do the assistant's steps reach the canvas?
- Owner (2026-12-14, poll message 2297): applied to the open canvas at once, each one undo step, nothing saved until the person presses Save (`workflow/decisions-made-product-234.md`). No proposal card.
- The assistant uses the operations an agent already has for a canvas (`workspace/agent-canvas-overview.md`): add, move, size, restyle and remove a layer, set a text, add a scene. In a talk asked from the open canvas the answer carries the operations instead of writing a file; the editor runs each through its own command functions, so each is one step of the editor's undo.
- Each step is a row of the work list ("Moved the title", "Set the background"). Under the list a quiet line: "2 changes applied to the canvas · Undo", which undoes the job's steps together.
- An operation the document refuses (a layer gone, a locked layer) is a row with its reason; the rest go on.
- If the person changed the canvas since the request was sent, the operations run on the canvas as it now stands and a refused one says so; nothing is overwritten.
- Closing the canvas without Save drops the steps as it drops the person's own.

## What must not be skipped?
- Search first: the editor's undo stack and command functions, and the agent canvas tools' operation list; no second set of operations is written.
- The editor's keys, the layers list, export and Save work as before; the canvas's tests pass.
- A request sent from the canvas with nothing chosen and scope "Canvas" may change any layer; with "Selection" an operation on a layer outside it is refused in the browser and listed.
- `tests/assistant_canvas_test.php` (the outline's limits, an oversized one refused, an operation outside the selection) and a Node test of applying and undoing a job's steps.
- `ui/image-editor-assistant.md` is written; `ui/image-editor-overview.md` gains its line.

## Screen check?
- Light and dark, 1440 and 390 px. AC4: the tab holder; the tab with a talk; the segment with and without a selection. AC5: a job of three steps applied; the quiet line's Undo; a refused operation's row; Save afterwards.
