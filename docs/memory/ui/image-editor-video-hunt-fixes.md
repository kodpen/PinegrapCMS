---
name: image-editor-video-hunt-fixes
description: Canvas video since the #13341 hunt: closed scenes' clips heard and playing, a clip held through a scene transition, a locked clip unchanged, 20 sounds, uploads into a reopened project
module: image_editor
---

## How do a closed scene's clips play?
- On the stage: `clipsUpdate()` (the clip part) takes the scene under the playhead (`M.sceneAt()`); in a closed one it draws that scene's clips (`M.sceneView()`) at the scene's own time. Before #13341 only the open scene's clips moved, so a closed scene's video stood still or stayed hidden while playing.
- Their sound: `soundsMore()` gives every scene's clips, each from `M.sceneStartAt()`, to the play bar and to the mix of a saved MP4 or WebM. Before, a closed scene's clip was silent in both.

## What does a scene transition show of a clip?
- The scene leaving is drawn at its duration, where every clip is off its span (`M.clipAt()`). `clipFramesAt()` asks that moment as the ms before it, so a clip running to the scene's end holds its last frame; before, the video vanished for the whole transition, on the stage and in the export.

## What may a locked clip do?
- Nothing but be selected: its bar and grips on the tracks select it (`clipDown()` returns), and its Clip tab's sliders (source in, out, start, corners, volume), speeds, mute and the transition's time are off, as its Effects, Split, Detach sound and Replace were. Before, a drag or the Clip tab still moved, trimmed or sped it.

## Why are Split the sound and Duplicate off at 20 sounds?
- `M.soundList()` reads the first `SOUND_MAX` (20) entries, so a 21st pushed the last sound out of the list (the undo step dropped it from sight and play). `soundsFull()` turns both tiles off and the functions do nothing then; Delete stays.

## Where does a video or sound from this computer land in a reopened project?
- A video project made on an unsaved canvas opens as its own canvas and names its MP4 or WebM as the file. `video_upload` and `sound_upload` sent that through `pg_image_editor_file()`, which refused it ("This file cannot be opened in the Artifact Canvas."). `pg_image_editor_upload_folder()` now takes such a project's folder as action `animation` does (ERP document refused); the folder's bin and edit right are checked after it as before.

## How is it checked?
- Under Node: `tests/image_editor_clip_scenes_sound_test.php`, `image_editor_clip_locked_test.php`, `image_editor_sound_full_test.php`; the upload's wiring: `image_editor_upload_self_canvas_test.php`. No browser run.
