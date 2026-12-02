---
name: bug-hunt-areas-pptx-save
description: Bug hunt of a presentation saved as .pptx and the Artifact Canvas's Save menu (2026-12-02): three faults fixed, what read clean, the sandbox walk with LibreOffice, what was left
---

## What was the area?
- The presentation steps CP3, CP3b, CP3c (`ui/canvas-presentation-doors.md`): what counts as a presentation, `includes/fn/office_pptx_write.php`, the canvas save in `includes/fn/image_editor.php` (`pg_image_editor_save_canvas()`, `_take_slides()`, `_take_boxes()`, `_pptx_open()`, `_canvas_keep()`), the editor's `saveKind()`, `drawSlides()`, `M.slideBoxes()`, the Save arrow's rows and the .png canvas notice (`pg_image_editor_scenes.js`). CP5 (#12897) left alone.

## What did it fix?
- A picture from this computer on a scene other than the open one was not sent with the save, so the document was not kept and the saved .pptx (or .png) reopened with "This file cannot be opened in the Artifact Canvas." The save hook now sends every scene's (`ui/image-editor-canvas-save.md`).
- File Manager: every save of a New presentation showed the warning toast "Created as Name.pptx.": `onSave` compared the name with the name typed plus `.png`. It now adds the saved kind (`response.kind`).
- "Save as a video…" opened Save animation on GIF the first time: the first draw falls back before the video formats are known. `M.animShown()` takes MP4 once known (`ui/image-editor-presentation-save.md`).
- Tests: `tests/image_editor_pptx_save_test.php` (`save_sends_every_scene_picture`, `new_file_saved_notice`, `video_row_format`).

## How was it walked?
- `setup_sandbox.sh`, headless Chromium, panel in Turkish: New Presentation with 1 and 5 scenes (texts, a rounded rectangle, a soft ellipse, a picture from this computer on scene 3) saved at 1,440 and 390 px, light and dark; the menu's rows, the scene's PNG into Files, Save as a copy, Save over the .pptx, Save as a video; a New image saved as .png, given a second scene, saved, its notice and "Save as a presentation".
- Each .pptx converted by LibreOffice (headless) to PDF and looked at: plain scenes as its own text boxes and shapes, the picture in place, names and order kept; reopened in the editor with every scene.

## What read clean?
- The writer's parts, size rule, escaping, box XML and refusals; the kind rule and a replace across kinds refused; slides checked at the board's size; boxes refused whole; the version kept as `pptx` and the open path; the rows' order and conditions; the notice once and the switch to the .pptx.

## What was left?
- A presentation is sent in one request (every scene's JPEG, a plain scene's pictures as PNG up to 4096 px): photo-heavy decks can pass PHP's `post_max_size` and fail with a bare error; the upload part's chunked path does not take it.
- A .pptx's kept versions are not listed in the editor: `pg_image_editor_pptx_open()` answers `versions: 0` and action `versions` reads the file as a picture.
- On a phone the File Manager's "{name} was created." toast covers the editor's tool row for its time, and it says "created" after a save over the file too (New image as well).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/image-editor-presentation-save.md, docs/memory/platform/office-pptx-write.md
