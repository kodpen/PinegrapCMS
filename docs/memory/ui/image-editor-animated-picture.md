---
name: image-editor-animated-picture
description: An animated WebP, GIF or APNG on the Artifact Canvas is a clip: how a layer is made of such a file, what decodes it, a browser without ImageDecoder, open, import, upload
module: image_editor
---

## What is an animated picture on the canvas? (#22354)
- A clip (`image-editor-clip.md`): a `video` layer with `picture: true`, `sound: false`, its file by `fileId` and `src`, its own row, cut, start and speed. Before, it was a picture layer that moved by itself: the timeline stayed empty and an animated save painted one picture.
- The document holds no picture of it. Transparency is kept on the stage, the bar and in GIF, APNG, WebP and PNG saves.

## How is a layer made of an animated file?
- The file must be in Files. `editor.clipPicture({ id, name, url }, { k, spot, at })` does all of it: `k` the largest share of the view, `spot` a drop's place, `at` a centre `[x, y]`. It answers a promise of `true` (taken) or `false` (still, or no clip can be kept: add a picture layer). A browser `File` works too: it is uploaded first (`video_upload`).
- Its parts: `M.picAnim(bytes)` (null for a still), `X.video.open(bytes)`, `editor.clipAdd({ id, name, url }, place)` with `place(width, height)` → the box, and `M.clipNew(file, { length, width, height, sound: false, picture: true }, box, start)`.
- It lands on top (a video goes to the bottom), at the playhead.

## How long is the canvas then?
- `M.clipPictureLength()`: as long as the clip where nothing else moves (no clip, motion, base move, second scene or sound); else no shorter than it was. `M.clipLength()` does not round up to 0.1 s when a picture clip ends last, so a loop has no hold at its end.

## Who reads the file?
- `M.picAnim()` reads size, pictures and delays by the bytes (GIF, PNG `acTL`, WebP `ANMF`). A delay of 10 ms or less counts as 100 ms, as browsers do. A file under 1 s (the shortest canvas) is repeated in whole rounds.
- The pictures come from the browser's `ImageDecoder` (`PictureSource` in `pg_image_editor_video.js`), no library.
- Without one, or for a file it cannot decode, the source has `still`: the first picture on the stage and in every save, "This browser cannot play it" on the bar and a note in the panel.

## What does opening one do?
- The open answer's `file` has `animated` and `folder`; `openFile()` of the clip part opens a clear canvas of the picture's size with the one clip. Save writes a new file in that folder, never over the picture. Versions is hidden: the canvas has no file yet.
- Optimise, an editor on a `src` and the mini bar keep it a picture; there the notice "An animated image is saved as a still copy." stands.

## Where does it stay a picture layer?
- A callback save (Workspace) and a canvas with no folder; a photo opened without a canvas; a frame or a slot, which takes it as a still.

## What does the server do?
- `pg_image_editor_clip_format()` names `gif`, `png`, `webp` for an animated one only, so `video_upload` refuses a still.
- `pg_picture_tr_clip_sources()` reads videos alone: a language's copy of an animation with such a clip waits for a panel.

Tests: `tests/image_editor_animated_picture_test.php`.
