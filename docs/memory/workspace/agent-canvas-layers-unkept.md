---
name: agent-canvas-layers-unkept
description: Why an agent's or Pinegrap AI's canvas did not keep its layers: layers_kept and layers_why when a canvas is drawn, the reason inside a refused edit, the assistant's tool answer
module: image_editor_unkept
---

## What does the API say when a canvas's layers cannot be kept?
- Drawing one (`POST /workspace/channels/{id}/canvases`): a document that may not be kept is refused before anything is posted (422), with its own reason. When the version cannot be written after the message was posted, the status stays 201 and the answer says `layers_kept: false` and `layers_why`; the message then carries an empty picture. Kept: `true` and `''`.
- Changing one (canvas edit, animation, a photo, a drawing drawn anew) and adding a drawing to a page: nothing is written, so it is a refusal with the reason, 422 for the document, 503 for the version; a version saved meanwhile stays 409.

## What does Pinegrap AI say?
- `draw_canvas` and `edit_canvas` (`includes/workspace/canvas_ai.php`) give the model the same reason in `error`, so its sentence to the person names it. Claude's talk route runs the same tools and answers that error as 422.

## Where does the reason come from?
- The codes are those of `pg_image_editor_canvas_keep()`'s last argument and of `pg_image_editor_canvas_unkept_why()`: `too_large`, `svg_picture`, `picture`, `no_versions`, `failed`.
- The sentence is `pg_image_editor_canvas_layers_why_text($why)` (`includes/fn/image_editor_unkept.php`). It is not the one of a person's save: that one says that the picture is there, and an agent's canvas has no picture yet or was not changed.

## Why?
- Every refusal said "a picture inside the SVG has to be a file of the site", also for a canvas over 1 MB, and a drawn canvas whose version was not written answered as if its layers were there.
- Not covered: `ws_canvas_from_svg()` names its own refusal (`canvas_svg.php`), and a canvas saved into Files answers `layers_kept` without a reason (`agent-canvas-save-layers.md`).
- Tests: `tests/workspace_agent_canvas_unkept_test.php`.

Related: docs/memory/workspace/canvas-sent-layers-word.md, docs/memory/ui/image-editor-canvas-save-kept.md
