---
name: assistant-talk-canvas-files
description: The pictures of Files an assistant puts on a canvas in a talk: one reader for the open canvas and the talk's designs, and a size never stored measured, never 1 x 1 (#16579)
module: image_editor
---

## Which files may a talk's canvas take?
- Architect (2026-12-19): in a talk, both paths read the asker's Files with the same reader, `ws_talk_canvas_file_reader()`, for both assistants. The open canvas's steps always did; a design's edit (`edit_canvas`, Claude's canvas route action edit) now does too (`ws_talk_canvas_design_files()`, by `file_id` or the file's address), then a file the talk's own lines carry.
- Symptom: store-home-lamp.jpg went on the open canvas but a design of the same talk refused it with the channel's rule ("a file of this channel, or with files:read a public file").
- In a channel the rule is unchanged (`ws_canvas_write_file_resolver()`).
- The talk's refusal says: "The picture is a file of Files the person who asked may open, named by file_id or its address." (`ws_canvas_ai_picture_refusal()`).

## What when the size was never stored? (#16579)
- `files.image_width`/`image_height` NULL used to give the step `natural` [1, 1]: the picture landed 1 x 1, or square with `w`.
- Now the reader measures the file on the disk (`ws_talk_canvas_file_size()`, `getimagesize()` on `pg_file_local_copy()`); when that fails the step carries no `natural`. A free photo of unknown size carries none either (`ws_canvas_ai_photo_step()`).
- `pg_image_editor_assistant.js` measures a picture step without `natural` (`assistMeasure()`, an `Image`'s natural size) before the job runs, as the canvas's own "Picture from Files" does; one it cannot load is a row "Not done: the picture could not be loaded." `pg_image_editor_model.js` is not changed.

## Tests?
- `tests/assistant_canvas_photos_test.php` (`_unknown_size`, `_talk_files`).

Related: assistant-talk-canvas.md, assistant-canvas-photos.md, ui/image-editor-assistant-steps.md
