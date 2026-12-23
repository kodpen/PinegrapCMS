---
name: image-editor-svg-fonts
description: Words left in a drawing (an svg layer of the Artifact Canvas) are painted in the site's font: which face a word names, how its file goes into the layer's picture and the stage, what never holds it
module: image_editor
---

## In which font are the words of an svg layer painted?
- In the face they name, on the stage and in every picture of the canvas (save, export, thumbnail). An SVG painted as a picture loads no web font of the page: before CQ11 of the plan canvas-drawing-quality its words fell back to a font of the computer, beside a text layer in the right one.
- The word's font list is read as a browser reads it (`M.svgWordFamily()`): the first family of the Google catalogue or of the site's styles counts; a system font before it ends the search. No such family: painted as before.
- The face is the computed one of each text and tspan (weight, italic, class rules and inheritance included).

Related: docs/memory/ui/image-editor-svg-picture-frame.md, docs/memory/ui/image-editor-outline.md
