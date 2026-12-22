---
name: image-editor-assistant-line-scene
description: An assistant's answer on the Artifact Canvas runs with the scope, the chosen layers and the scene of the line it answers (#17729): closed scenes, deleted scenes and layers, reused ids
module: image_editor
---

## Which scope and scene does an answer run with?
- Those of the line it answers, not of the last line sent or the scene open by then. `assistExtra()` writes `assistAsked` (`assistLine()`: scope, chosen layers, the scene's mark and name, its layers' marks); when the talk says the line went out, `assistLineSent()` keeps it as `assistSent[id]`, and `assistRun(ops, line)` reads it.
- Before #17729 one `assistAsked` served every answer: a Canvas line's steps were refused as "outside the layers chosen" after a Selection line, and a new shape landed on a scene opened meanwhile.

## What when another scene is open?
- The steps run on the line's own scene, which stays closed: `onScene()` opens it (`M.sceneOpen()`), runs the step and opens the person's scene again, all inside one `change()`, so a step is still one undo step and Undo or the quiet line's Undo needs nothing of its own. It works while the scenes play.
- `change()` carries followers (`M.attachKeep()`) of the open scene only, so a step on a closed scene calls it itself.
- The scene gets a new `layers` array: the strip keeps a closed scene's thumbnail by that array.
- A `scene` step adds after the line's scene and the answer's next steps go there; it opens for the person only when the line's scene was the open one.

## What when the scene or a layer was deleted?
- Each step is a row "Not done: Scene 2 is no longer on the canvas." (`assistGone` with the scene's name); nothing else is changed. Undo of the deletion brings the scene back and an answer after it runs.
- A deleted layer is `gone`, also when a new layer has its id; that new layer is not one of the chosen.

## Why marks and not ids?
- Ids are given again: `M.sceneNewId()` and `newId()` count from the list's length, a copied scene's layers share their ids, and a canvas back to one scene has no `doc.scenes`.
- `assistMarks(doc)` gives each scene and layer a number never used twice, in a WeakMap by document (the live one and the history's snapshots), followed at every `change()` and `restore()`; nothing is written into the document. One scene becoming several, or the other way, is matched by the `layers` array.
- Another file opened in the same editor (a new history and another `fileId`) starts new marks, so a waiting answer does not touch it.

## And the picture a line carries?
- `assistPicScene` is the mark of the scene drawn; a line sent within the 300 ms after a scene opened goes without the other scene's picture.

## Tests?
- `tests/assistant_canvas_test.php`: `test_assistant_canvas_line_*`, on the real model and history under Node.

Related: image-editor-assistant-steps.md, image-editor-assistant.md, image-editor-scenes.md, docs/memory/designer/canvas-answer-runs-on-sender-only.md
