---
name: canvas-slides-preview
description: A canvas of two scenes or more outside the editor (CP5): Slides in the file window, Quick Look and a channel, the card's pill and Present, the doors that answer its document
module: image_editor
---

## What does a canvas of several scenes show outside the editor?
- From two scenes on (`doc.scenes`), the file window, Quick Look and a channel's Preview draw it as the .pptx preview's Slides view (`office-pptx-slides-preview.md`): thumbs, the chosen scene, "1 / 5", keys; no Text tab, no notes. One scene: its picture, as before.
- The head holds "Present" for every reader and, where the reader may edit, "Edit in Artifact Canvas", opened through the editor's own open (`openImageEditorFor()`, a channel's `editImage()`), never from the preview's answer.
- In Quick Look from 576 px the stage pads its sides past the folder arrows for the Slides view (`view_folders.php`, #13108): the previous-file arrow lay over the thumbnails, and a press there left the file.
- Below 576 px the strip lies under the slide across the stage's middle: the folder arrows go to the stage's foot while it shows Slides (#15018); before, the next-file arrow lay over the second thumbnail.
- A channel's Preview gives the Slides view (a canvas or a .pptx) a margin, `.ws-preview-office > .office-slides-view` (#15018): its body has none, and the head stood against the dialog's edge with Present's focus ring cut off.
- A channel's canvas card, once in view, shows the first scene drawn in the browser, the pill "5 scenes" (`pg-pill`) and Present under it; a click on the picture opens the Slides view. A joined card (`workspace/canvas-card.md`) puts them on its Drawing part.

## How are the scenes drawn?
- `pgOfficeView.renderCanvas(box, doc, strings, options)` (`pg_office_view.js`) makes one page a scene with `M.sceneView()` (`slides.canvasPages()`) and calls `renderSlides()` with `canvas`; the scenes' pictures load from their own addresses. Nothing is rendered or kept on the server.
- Present plays as the canvas says (`doc.present`, `ui/image-editor-present.md`): Play or Pause beside Close and the key P, each scene's stay from `M.presentStay()`, `presentNext()` with loop, `presentAutoStart()` (never under reduced motion). Scenes are drawn at rest, without their motion.
- Data layers: in a channel from the reader's rows (`canvas_data`, `PGWsCanvasPicture.sceneDoc()`); in the File Manager with no rows.

## Which door gives the document?
- File window: `explorer_file_get` answers `canvas_doc`. Quick Look: `explorer_office_preview` with `canvas: 1` for a PNG, with `can_edit`. What each may answer and to whom, and that nothing goes on a public address, a short link, a share or the guest page: the architect's decision in `ui/canvas-presentation-doors.md`.
- Channel: `workspace_file_save.php?message=<id>` `{action: 'canvas'}` (`&part=drawing` for a joined card), as the card's picture reads it; the message payload says `canvas_scenes` (a LIKE on the newest version's `"scenes":[{`), and the count is learnt from the document.
- What is answered: `pg_image_editor_canvas_slides_doc()`: the newest document (`pg_image_editor_canvas_open_doc()`, so none once the file was changed outside the editor), only for a PNG canvas of two scenes or more.

## How is it tested?
- `tests/canvas_slides_view_test.php`: the answer by scene count, a changed file answering none, the doors' checks before the answer, the view by scene count, the pages from one document (`M.sceneView()` under Node), the pill. Opened on a sandbox (PR #12897): file window, Quick Look and channel with canvases of 1 and 5 scenes, Present from each, 1440 and 390 px, light and dark.

Related: docs/memory/platform/office-pptx-slides-preview.md, docs/memory/platform/office-pptx-present.md, docs/memory/workspace/canvas-card.md, docs/memory/ui/canvas-presentation-doors.md
