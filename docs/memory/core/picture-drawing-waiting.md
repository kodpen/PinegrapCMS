---
name: picture-drawing-waiting
description: A drawing of POST /files/drawings the server could not draw: its mark, the rows of the panel's footer tag, actions drawing and drawing_take, a photo's overlay
module: picture_drawing
---

## Which drawings into Files does it draw?
- Those of `POST /files/drawings` the server could not draw (`api/api-file-drawings.md`): rows `{file_id, drawing: version}` before the languages', from `pg_picture_drawing_queue()`; its mark `picture_draw_<md5>_files.mark` is cleared when none waits and set again by the daily prune.
- `PgImageEditor.parts.drawPending(fileId, version)` reads the document (action `drawing`), draws it as a save does and posts it once (`drawing_take`): the picture, or a photo's overlay, which the server lays over version 1. Drawn or changed meanwhile it answers 409 and the row is skipped.
- Only a document with `by: {"kind": "files"}` is listed or given (`pg_picture_drawing_waits()`): a talk's pending picture is one person's, and a manager's page may edit every folder.
- The actions pass the editor's own gates for the file (`pg_image_editor_file()`: bin, ERP document, edit right, a Workspace file's readers).
- Of two browsers one is taken: `pg_picture_drawing_claim()` changes the version by its old hash, then writes the version's copy and the file; the Studio's `ai_picture_take` uses it too.
- Built in #18882. Tests: `tests/picture_drawing_test.php`, `tests/picture_auto_test.php`; the drawing itself on a sandbox.

Related: docs/memory/core/picture-text-auto-panel.md, docs/memory/api/api-file-drawings.md
