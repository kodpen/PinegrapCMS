---
name: image-editor-workspace
description: Workspace canvas (E16 #4762, E16b): New canvas in a channel or note, saved with its document in file_versions and its pictures as files beside it, opened again with its layers
---

## Where does "New canvas" start?
- A channel's composer, Insert menu (`newCanvas()` in `workspace.js`): a 1080 white artboard, the New image dialog first; "Send the canvas" posts it as the person's own message (`?channel=<id>`), the picture showing in the message as any image does. "New presentation" under it: `newCanvas(true)` (`image-editor-new-presentation.md`).
- A note's toolbar, beside the paperclip (`drawCanvas()`): the note is saved first, the canvas kept as the note's file (`?note=<id>`, `ws_note_file_store_bytes()`), linked where the caret was once the editor has closed (the open() promise: while the editor is open the caret is in its dialog and the link was lost).
- The notes screen prints the editor's loader too (`ws_screen_assets()`, modes channels and notes).

## How is a canvas saved?
- `save.url` with an artboard sends the PNG the editor draws (`picture`, `drawArtboard()`) in place of the overlay, and `name` (core `send()`). `ws_canvas_picture()` checks it against the artboard size (`pg_image_editor_take_png()`) and recompresses it.
- The document is kept beside the file written as a `file_versions` row, source `new` (`ws_canvas_keep()`, around `pg_image_editor_canvas_keep()` that Files shares): the canvas's file, or the new file a replace or a sent copy wrote. One that may not be kept (over 1 MB, a picture still a `data:` URL: `pg_file_versions_doc_storable()`) leaves only the picture.

## What happens to a pasted or uploaded picture in a canvas? (E16b)
- The editor's save hook sends it as `pictures` [{id, data, name}] (same as Files). Before the document is kept, `ws_canvas_pictures_keep()` writes each one as its own `files` row in the folder of the canvas's file (the channel's or the note's folder, so whoever reads the canvas reads its pictures), through the site's upload cap and the Workspace file size, and `ws_canvas_pictures_point()` points its layer at it (`src`, `fileId`).
- Equal bytes on two layers are one file (#18991). The answer carries `pictures` (layer id => {id, url}) for `takePictures()`.
- Not `pg_image_editor_pictures_saved()`: that one checks File Manager edit access (`check_edit_access()`), which a Workspace member may lack.
- A picture that cannot be kept (blocked name, too big, a canvas file without a folder) stays a `data:` URL: the document is not kept, the canvas opens as a flat picture and the screen says so (`workspace/canvas-sent-layers-word.md`). The picture files stay when the message is deleted, as Files' do.

## How does it open again?
- "Edit the picture" on a message first asks `workspace_file_save.php?message=<id>` `{action: 'canvas'}`: `ws_canvas_open_doc()` (= `pg_image_editor_canvas_open_doc()`) answers the newest version's document while the file still holds its pixels and it is a canvas (`ws_canvas_is_doc()`: v 1, artboard, no source), else null.
- With a document the editor opens `{blank: doc.artboard, doc}`: `M.canvasOpenDoc()` gives the editor's document, texts and shapes editable, and the New image dialog is not asked. Save with an artboard document on `?message=` replaces or sends the canvas as a picture does.

## How is a channel's canvas saved to Files? (#10858)
- Architect (2026-11-20): "Save to Files" is the File Manager, into a folder the person picks and may edit, offered only to someone who may edit a folder; every save checks the folder again; a copy, the channel's message unchanged. How: `image-editor-send.md`.

## Where is it tested?
- `tests/workspace_canvas_test.php`: `ws_canvas_is_doc()`, `ws_canvas_doc_json()`, `ws_canvas_file_name()`, `ws_canvas_picture_name()`, a pasted picture pointed at its file and opened again as a layer (`canvasOpenDoc()` under Node), the save order, the labels.
