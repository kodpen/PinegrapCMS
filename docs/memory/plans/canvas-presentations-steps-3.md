---
name: canvas-presentations-steps-3
description: Plan canvas-presentations, CP3b: a presentation saves as a .pptx, a slide per scene; the scene's PNG under the Save arrow; names, doors, tests
---

## Where is the plan?
- `canvas-presentations.md`; the decision: `workflow/decisions-made-product-131.md`; the save today: `ui/image-editor-canvas-save.md`, `ui/image-editor-new-presentation.md`.

## CP3b: what is a presentation?
- A canvas opened with the option `presentation`, or whose document has two scenes or more, wherever it was opened from (File Manager, a channel, a note).

## CP3b: what does Save write?
- A `.pptx`: one slide per scene in the strip's order, the slide's size the artboard's, the slide's name the scene's, each slide one picture of the scene at rest filling it (JPEG 0.9, as the PDF's pages).
- The editor sends the scenes' pictures; the server writes the file with a writer of its own, `includes/fn/office_pptx_write.php` (ZipArchive, as the new .xlsx and .docx of `platform/office-new-files.md`). Pure parts tested by reading the file back with the house's .pptx reader: slide count, size, order, names.
- `pg_image_editor_save_canvas()` takes the kind: new, replace (a .pptx over a .pptx only) and copy; `pg_image_editor_canvas_keep()` keeps the document as the newest version, as for a PNG.
- Opened again: the document while the file still holds those bytes; a .pptx changed outside opens as a design file (`ui/image-editor-design-file.md`), scenes of one canvas.

## CP3b: the Save button (the document head's split button)
- On a presentation: "Save" writes the .pptx. Under the arrow, in this order: "Save a copy", "Save this scene as a picture (PNG)", "Save as a video…", "Save as an animated picture (GIF)…", "All scenes as a PDF…" (CP3's row), "Export settings…".
- Owner (2026-12-01, channel message 218): the top bar's "Save animation" button leaves; its two rows under the arrow open the Save animation dialog on MP4 and on GIF, every scene taken as today. The dialog keeps its other formats.
- On a canvas of one scene that is no presentation: "Save" as today, the same two rows under its arrow.
- A canvas kept as a .png that has gained a second scene: "Save" still writes its .png (a replace keeps its type), a notice says once "This canvas has {n} scenes. Save it as a presentation to keep them in one file." with the button "Save as a presentation", which writes the .pptx beside it and goes on in that file. The .png stays.
- CP3's note "The picture is scene {n} of {total}" stays on the picture row's result.

## CP3b: names and doors
- The File Manager's name window for New presentation shows ".pptx"; a typed ".pptx" or ".png" is dropped from the title. The head shows the name with .pptx.
- File Manager and Quick Look: a .pptx is previewed as slides as any .pptx; one that holds a canvas document has "Edit in Artifact Canvas" in its head for a person who may edit it. CP5 adds nothing for it.
- A channel's or a note's canvas stays the Workspace's own canvas with its card (first scene's picture); its download and "Save to Files" give the .pptx when it is a presentation.
- Agents: `workspace/agent-canvas-save.md`'s save answers the .pptx for a canvas of two scenes or more; the formats list says so.

## CP3b: tests and screen check
- The kind chosen by option and scene count; the writer read back; replace refused across types; the arrow's rows by kind; the notice once; the name window's ending.
- Sandbox: New presentation from the File Manager, three scenes, saved, closed, opened again and changed; the same from a channel; the file downloaded and opened in PowerPoint or LibreOffice (say which in the PR); a .png canvas given a second scene; 1,440 and 390 px, light and dark.
- Memory: `ui/image-editor-canvas-save.md`, `ui/image-editor-new-presentation.md`, a file for the writer under `platform/`.

Related: docs/memory/plans/canvas-presentations.md, docs/memory/plans/canvas-presentations-steps-4.md
