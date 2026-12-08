---
name: bug-hunt-areas-canvas-starts-frames
description: Bug hunt of the Artifact Canvas's Start from a design, photo frames, text styles, Elements and Resize to other sizes (2026-12-08, PR #14324): three faults fixed, what read clean
---

## What was the area?
- `assets/js/pg_image_editor_starts.js`, `_frames.js`, `_textstyles.js`, `_elements.js`, `_resize.js` (`bug-hunt-areas-12.md`), with their tests. The model sections had been read clean on 2026-11-29 (`bug-hunt-areas-artifact-canvas-content.md`); this hunt read the editor side.
- Left alone: `pg_image_editor_design.js` and `image_editor_design.php` (an open hunt on `.pptx` designs held them).

## What did it fix? (PR #14324)
- A filled frame whose photo was being moved ("Move the photo") put the faint rest of the photo round the frame into an SVG save and a scene's thumbnail made meanwhile: `frameNode()` drew it for every drawing. Now only while the stage draws its layers (`frameStage`, `ui/image-editor-frames.md`).
- "Choose a picture" for a frame after one for a "Your picture" box left the box's picking on: the first picture filled the frame, the next replaced the box. Each picking now ends the other.
- "Resize to other sizes": after another scene was opened, the line named a small text from the wrong scene (or dropped it) and Show could pick a layer of the scene now open; entries of the open scene were `''`. Make now writes the open scene's id (`ui/image-editor-resize.md`).

## Which issues did it open?
- None.

## How was it checked?
- Node tests, each red before its fix: `tests/image_editor_frames_test.php` (faint photo stage only, one picking), `tests/image_editor_resize_test.php` (line after a scene switch). No browser: the faults sit in code the Node harness reaches.

## What read clean?
- Starts: the designs read once, tiles and purpose chips, the pick a chip hides, Blank and closing the row, the dialog's Create with a design, text fit and anchor, the box filled from Files or this computer and what it keeps.
- Frames: the layer type's stage and save drawings, a turned frame's photo move, zoom, remove, a drop on a frame, the Sticker and Image panels, Escape.
- Text styles (the three Add buttons, font pairs, the group a pair makes), Elements (sets, colour and width, Select's and Sticker's panels), Resize (target, names, Make's chain and its stop on a failure).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/image-editor-content.md
