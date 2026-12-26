---
name: image-editor-frames-empty
description: The Artifact Canvas's question before a save, export, download or send with an empty photo frame - what counts as empty, the three answers, the same warning in the API and the assistants
module: image_editor
---

## What does a person see before a save with an empty photo frame?
- "3 picture frames are still empty", that each comes out as a grey shape with the words "Your picture", and, on a canvas with scenes, on which ones ("On: Cover (2), Scene 2 (1)", at most five named).
- "Go to the first one" (focused; opens its scene, selects it, writes nothing), "Take the empty ones out" (one undo step, then the output goes on) and "Go on as it is". Escape writes nothing. It never blocks.
- Symptom it fixed: a layout with one frame left empty went onto a customer's page with a grey "Your picture" box.

## Which outputs ask?
- Save, Save as a copy, Save as PowerPoint and a channel canvas's own save (all through `writeSave()`), Save to Files, a send to a channel, Download, Save animation (GIF, video, PDF) and other sizes (`resizeMake()`).
- Once an output, never once a scene. Download counts the open scene alone, as it draws only that; the others count every scene.
- Not asked: nothing to write, a save still running, and "Save mine as the newest" over a newer version (`save(mode, true)`): that save was answered for. "Save as template" and the redraws of a language do not ask.
- The export panel, Save animation and the Save to Files window also show the count as a line (`framesEmptyLine()`).

## Which frame counts?
- A `frame` layer without a picture or without its size, from Elements, a layout or a device alike, a locked one too. Not a filled one, a hidden one, or one whose turned box lies wholly outside the artboard (a photo's crop).
- `M.framesEmpty(doc, openOnly)` and its PHP twin `ws_canvas_empty_frames()` count the same; `M.framesDrop()` takes them out by scene, since a copied scene keeps its layers' ids.

## Where is the code?
- `pg_image_editor_frames.js`: `framesEmptyAsk()`, `framesEmptyGo()` and one wrapper over the output methods. `save()` decides whether there is anything to write, `writeSave()` writes; a new output method joins the wrapper's list.
- Escape forgets `asPresentation`, or the next plain save would write slides.

## What do the API and the assistants say?
- `includes/workspace/canvas_empty_frames.php`. Reading, creating or editing a message's canvas answers `empty_frames` (layer, name, scene) and `warnings`; saving it into Files and the rehearsals answer `warnings` (with the check of the drawing, `workspace/assistant-looks-at-canvas.md`).
- An assistant's edit of a channel's canvas and its steps on the open canvas answer `warning`, with the count, so it tells the person.

Tests: `tests/image_editor_frames_test.php`, `tests/workspace_canvas_empty_frames_test.php` (holds the two counts together).

Related: docs/memory/ui/image-editor-frames.md, docs/memory/ui/image-editor-layouts.md, docs/memory/api/workspace-canvas-api.md
