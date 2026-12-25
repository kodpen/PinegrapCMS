---
name: canvas-notes-for-assistant
description: Plan (owner 2026-12-24): notes pinned on the Artifact Canvas for the assistant: a pin, an area or the chosen layers with a note, chips above the writing box, told to both assistants; steps CN1-CN4
priority: 6
---

## Why?
- Owner (2026-12-24, `workflow/decisions-made-product-335.md`): a person points at a place on the canvas, writes what should change there, and the notes go to Pinegrap AI or Claude with an optional message.
- Read first: `ui/image-editor-assistant.md`, `workspace/assistant-talk-canvas.md`, `ui/image-editor-assistant-picture.md`, `workspace/assistant-talk-rules.md`.

## What holds for every step?
- A note: `n` (1, 2, …), `text` (at most 500 characters), `scene`, and one place: `at` [x, y], or `box` [x, y, w, h], or `layers` [ids]. A pin or an area also names the topmost layer under its middle (`layer`). At most 20 a line.
- Notes travel in the outline as `notes` and are kept with it; nothing in the database, nothing in the canvas document, its versions or exports.
- A note's words are the person's request and are told beside the message; its place is told as data.
- With notes the line's scope is Canvas.
- Editor code goes into `assets/js/pg_image_editor_notes.js`; the model and the assistant part get only the lines that join it (`workflow/large-file-growth-check.md`).
- Everything Pinegrap AI is told, Claude's brief tells too; each gets its row in `workspace/pinegrap-ai-parity-register.md`.

## How are the screens put together?
- While the Assistant tab is open, a small floating bar at the bottom middle of the canvas, from the editor's kit: "Pin a note", "Mark an area", "Note on selection" (disabled while no layer is chosen), a count, "Remove all". It goes with the tab; on a phone it stands above the sheet.
- "Pin a note": a press on the canvas sets a round numbered mark there. "Mark an area": a drag draws a dashed frame with its number at the top left corner. Marks keep their place through zoom and pan, above every layer.
- A new mark opens a note box beside it: a text field "What should change here?", a confirm button and a remove button. Enter confirms, Escape removes a mark with no words. A press on a mark opens its box again; a mark is dragged to move it.
- In the Assistant tab, above the writing box, a row of chips that wraps: the number, the note's words in one line, under them the place ("Title layer", "Area on the canvas", "3 layers") and a remove button. A press on a chip shows its mark. The target line reads "3 notes" and the scope segment is disabled.
- The writing box stays under the chips; Send is enabled with notes and no message.
- A sent line shows its chips, read only; a press shows faded where the mark stood. The marks leave the canvas once the line is sent.
- Unsent notes are kept in the browser's session storage for that canvas.

## Which steps are there? (claim as `[plan:canvas-notes-for-assistant] CN1 — …`)
- CN1 (M) `free` The server: `notes` in `ws_talk_canvas_check()` (shape, limits, a layer or scene that is not in the outline refused), kept by `ws_talk_canvas_keep()`, told by `ws_talk_canvas_parts()` to both assistants, a line with notes and no message accepted, the notes on the sent line. Red tests first.
- CN2 (M) after CN1: the editor: the bar, pins, areas, notes on the selection, the note box, the chips, the scope, session storage, `notes` in `M.assistOutline()`. Node tests of the model. Screen check at 1440 and 390 px, keyboard alone too.
- CN3 (S) after CN2: the picture an assistant gets carries the numbered marks; a sent line's chip shows where its mark stood.
- CN4 (S) after all, by the architect: the topic files, the user-docs note, this plan deleted.

## What is not in the plan?
- A pen, text typed on the canvas, notes shared between people, notes kept as comments on a saved canvas, the Page Design Studio's Assistant (`workflow/decisions-made-product-335.md`).

Related: docs/memory/workflow/decisions-made-product-335.md, docs/memory/ui/image-editor-assistant.md, docs/memory/workspace/assistant-talk-canvas.md
