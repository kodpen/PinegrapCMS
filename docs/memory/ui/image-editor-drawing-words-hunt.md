---
name: image-editor-drawing-words-hunt
description: Bug hunt of a drawing on the Artifact Canvas: its import, the words taken out of it, and the saved picture of the browser and of the server against the canvas
module: image_editor, image_editor_words, image_draw
---

## What did the hunt read?
- The import of an SVG and "Take the words out" (`pg_image_editor_svg.js`, `includes/workspace/canvas_split*.php`, `canvas_svg.php`), Soft edge, Inner light and gradients on the stage and in a save, the server's drawing with its font fetch, and a picture translated by itself.

Related: docs/memory/ui/image-editor-svg-words.md, docs/memory/workspace/agent-canvas-words-apart.md, docs/memory/platform/image-server-draw.md
