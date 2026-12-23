---
name: image-editor-svg-pictures
description: Import of an SVG with pictures written inside it, Artifact Canvas: each becomes a picture layer, the art cut around it; what stays, what is left out, what the person is told
module: image_editor, image_editor_words
---

## What happens to a picture inside an imported SVG?
- Import takes it out as a picture layer in its place, the drawing cut around it as around a text (`workspace/agent-canvas-words-apart.md`). A document with pixels written inside an SVG layer is never kept, so before this such a canvas was saved as a flat picture.
- Its bytes go the way of a picture dropped from this computer: held in the open editor, at most 2,000 px a side, and written as a file of the site by the save. A canvas closed without saving leaves no file.

Related: docs/memory/ui/image-editor-import.md, docs/memory/ui/image-editor-svg-words.md, docs/memory/workspace/agent-canvas-words-apart.md, docs/memory/ui/image-editor-canvas-save-kept.md
