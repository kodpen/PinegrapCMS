---
name: canvas-sent-layers-word
description: A canvas sent to a channel or kept for a note without its layers says so: kept, why, why_text of workspace_file_save.php, the sentences, where each is shown
module: image_editor_unkept
---

## What does the save answer?
- The three saves of `workspace_file_save.php` (`?note=`, `?channel=`, `?message=`) answer `kept` (bool), `why` and `why_text` beside `pictures`, from `ws_canvas_keep()` (`includes/workspace/canvas.php`). The codes are those of a save into Files (`ui/image-editor-canvas-save-kept.md`); the status stays `success`: the picture is there. A photo's edit has no layers to keep and answers `kept: true`.
- The sentence is its own, `pg_image_editor_canvas_sent_why_text($why)`: the editor closes after this save, so "save again" would be no help. It says that the canvas opens again as one flat picture, and what keeps the layers next time.

## Where does the person read it?
- A channel (New canvas, Edit the picture) and a note (New canvas, Edit the picture): `canvasSaid()` in `workspace.js`, a warning notice of 20 seconds in place of "The canvas was sent."
- "Send to another channel…": the editor stays open, so its own line says "The canvas was sent to …" and the reason, until its Close. The open canvas is not marked unsaved.
- "Show on a canvas" of a table (`workspace_wtables.php`): the screen stays with a warning that lasts and a link to the channel, where a kept canvas goes straight to the channel.

## And a picture Pinegrap AI draws in a talk?
- `ws_talk_picture_draw()`: one left for a browser to draw is nothing without its document, so it is taken away and the tool answers an error; one drawn on the server stays and the tool's note says that its layers were not kept.

## Why?
- `ws_canvas_keep()` returned `kept` and no answer passed it on: the canvas closed as sent and opened again as one flat picture (#18803).
- Tests: `tests/workspace_canvas_sent_kept_test.php`.
- A canvas an agent or Pinegrap AI draws or changes in a channel: `agent-canvas-layers-unkept.md`.

Related: docs/memory/ui/image-editor-canvas-save-kept.md, docs/memory/ui/image-editor-workspace.md, docs/memory/ui/image-editor-data-show.md
