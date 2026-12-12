---
name: canvas-presentation-doors
description: Presentations in the Artifact Canvas as a whole: scenes saved as a .pptx, the 16:9 size, "New presentation" doors, Present, the Slides view outside the editor and its doors
module: image_editor
---

## What is a presentation?
- A canvas with scenes, no new table and no new kind of document; the word on screen stays "scene". It is saved as a .pptx, a slide per scene (owner 2026-12-01, `workflow/decisions-made-product-131.md`; `image-editor-presentation-save.md`).
- A canvas counts as one when opened by a "New presentation" door (`presentation: true`) or holding two scenes or more. One scene: strip folded, saves as before.
- A picture's editor (no `doc.artboard`) never has scenes.

## How is one made?
- The size "Presentation (16:9)", 1920 x 1080, first in `M.BOARD_PRESETS`; the doors: the File Manager's "New presentation" after "New image" and a channel's Insert menu's after "New canvas" (`image-editor-new-presentation.md`).
- The scene strip, a dock of every tool, opens unfolded on a presentation (`image-editor-scene-strip.md`).
- Outputs: "Save" writes the .pptx; under the Save arrow the open scene as a PNG, video, GIF and "All scenes as a PDF…" (`image-editor-presentation-save.md`, `image-editor-present.md`).

## How is it played?
- Present in the editor's top bar, with its bar and the play options kept in the document as `doc.present` (`image-editor-present-bar.md`), so whoever opens the canvas plays it the same, a saved .pptx too (`platform/office-pptx-present.md`). Never starts by itself under reduced motion.

## What does it look like outside the editor?
- A saved .pptx: the .pptx preview's Slides (`platform/office-pptx-slides-preview.md`), "Edit in Artifact Canvas" in its head while it still holds the saved bytes.
- A PNG canvas of two scenes or more: the same Slides view in the file window, Quick Look and a channel's Preview, drawn in the browser from its document (`platform/canvas-slides-preview.md`); a channel card gets the pill "{n} scenes" and Present.

## Which doors may answer a canvas's document? (CP5, #12897)
- Architect (2026-12-02): the File Manager's own doors, nothing new. The file window's `explorer_file_get` may answer `canvas_doc`; its reader passed `pg_explorer_file_editable_by()`, nothing widened.
- Architect (2026-12-02): Quick Look reads the document through `explorer_office_preview` (`canvas: 1`) under its existing checks (the ERP rule, `check_view_access()`, `pg_file_panel_content_verdict()`), with no new action name.
- Architect (2026-12-02): only the newest version (`pg_image_editor_canvas_slides_doc()`: none once changed outside the editor); the whole document only for a PNG canvas of two scenes or more; no version list, no table rows.
- Architect (2026-12-12): for a .pptx the canvas saved, `explorer_office_preview` answers `canvas_present`: the kept document's `present` member alone, never the whole document, only while the newest version still holds the saved bytes (#15019); a .pptx edited elsewhere gets null.
- Architect (2026-12-02): the folder list reads no document per row; a canvas is learnt as such when opened.
- Architect (2026-12-02): nothing on a file's public address, a short link or a share; the guest page shows only the drawn picture (its payload, `includes/workspace/guest*.php`, carries no `canvas_scenes`). Owner's 2026-11-01 rule: nothing published on the site (#4714).
- Architect (2026-12-02): "Edit in Artifact Canvas" only for a reader who may edit (Quick Look's `can_edit`: the document, not ERP, `pg_explorer_file_editable_by()`), opened through the editor's own open; "Present" for every reader.

## What was left out?
- Speaker notes, a second screen: not asked.
- A channel's or a note's canvas still saves a picture, not a .pptx (`image-editor-presentation-save.md`).

## Where is it drawn and tested?
- Drawing: `canvas-presentations-drawing.md`. Tests: in each file named above.

Related: docs/memory/ui/image-editor-new-presentation.md, docs/memory/ui/image-editor-presentation-save.md, docs/memory/platform/canvas-slides-preview.md
