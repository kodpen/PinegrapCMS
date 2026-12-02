---
name: image-editor-presentation-save
description: An Artifact Canvas presentation saved as a .pptx, a slide per scene (CP3b, #12794): what counts as one, kinds, reopening, the Save arrow's rows, the .png canvas notice
module: image_editor
---

## What is saved as a .pptx?
- Owner (2026-12-01, `workflow/decisions-made-product-131.md`): a presentation. `M.canvasSaveKind()`: a canvas with a file keeps its file's kind (.pptx or .png); a new one is a .pptx when opened by a "New presentation" door (`presentation: true`) or holding two scenes or more, else a .png.
- The editor draws every scene at rest at the board's size on white (`drawSlides()`, JPEG 0.9, as the PDF's pages) and sends `kind: 'pptx'` with `slides` [{name, data, boxes}], no `picture`. An unnamed scene is "Scene {n}".
- CP3c: a plain scene (only texts, pictures, rectangles and ellipses, unturned, no effect or motion: `M.slideBoxes()`) also sends its `boxes`, and the .pptx holds it as PowerPoint's own text boxes and pictures, its text typed in there; any other scene stays one picture (`platform/office-pptx-write.md`).
- Server: `pg_image_editor_save_canvas()` takes the kind (`pg_image_editor_canvas_kind()`): new, replace (a .pptx over a .pptx only, a .png over a .png; across kinds "Invalid request.") and copy. `pg_image_editor_take_slides()` keeps each JPEG only at the board's size, at most 50; `pg_pptx_write_slides()` writes the file (`platform/office-pptx-write.md`). The answer says `kind`.
- The document is kept as the newest version (`pg_image_editor_canvas_keep()`), its `file_versions.format` `pptx`; a replace first keeps the bytes it writes over.

## How does it open again?
- `pg_image_editor_open()` asks `pg_image_editor_pptx_open()` first: a .pptx opens as its document (`canvas: true`) while it still holds the saved bytes, else is refused there.
- File Manager: the preview's answer `canvas.document` says so; "Edit in Artifact Canvas" on the slides' row then opens the file itself (`openImageEditorFor()`), Save writing over it. A .pptx changed outside opens as a design file (`image-editor-design-file.md`).

## What is under the Save arrow?
- In this order: "Save as a copy" (core), "Save this scene as a picture (PNG)" (on a presentation, Files writable: the folder pick of `openFilesPick('picture')`), "Save as a video…" and "Save as an animated picture (GIF)…" (while something moves where Save animation is: `openAnimation('mp4' | 'gif')`), "All scenes as a PDF…", "Export settings…", "Save as template". Rows come from `M.saveArrowRows()`; parts' rows carry an `order` the menu sorts by (10, 20, 30, 40, 60, 70).
- "Save as a video…" opens Save animation on MP4: the asked settings wait (`M.animShown()`) until the browser says it makes MP4, GIF till then. Until 2026-12-02 the first open stayed on GIF.
- Owner (2026-12-01, channel message 218): the top bar's "Save animation" button was removed.

## What does a .png canvas with several scenes get?
- Save still writes its .png. After that save, once an editor (`M.pptxNoticeDue()`), the line says "This canvas has {n} scenes. Save it as a presentation to keep them in one file." with "Save as a presentation": a copy with `kind: 'pptx'` beside it; the editor goes on in the .pptx (`sent()` treats it as a new file's first save). The .png stays.
- The scene note "The picture is scene {n} of {total}." is not shown after a .pptx save.

## What is not done yet?
- A channel's or a note's canvas (the Workspace's `ws_canvas_*`, `save.url`) still writes a picture: its download and "Save to Files" giving the .pptx, and the agents' save answer (`workspace/agent-canvas-save.md`), are left for a later step.

## Where is it tested?
- `tests/image_editor_pptx_save_test.php`: the kind, the notice once, the rows and their order, the server's kind and names, slides written and read back, the open path, all scenes' pictures, the video row. `tests/office_pptx_write_test.php`: the writer.

Related: docs/memory/ui/image-editor-canvas-save.md, docs/memory/platform/office-pptx-write.md, docs/memory/plans/canvas-presentations.md
