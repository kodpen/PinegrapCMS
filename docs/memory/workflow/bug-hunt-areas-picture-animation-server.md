---
name: bug-hunt-areas-picture-animation-server
description: The bug hunt of the server's translated animations (2026-12-10): frames over runs, clips read by ffmpeg, the encoders and the video's mix; one fault fixed, what was read clean
---

## Which area was hunted?
- The server's side of a translated animation (#14711, #14715, #14719): `includes/fn/picture_server_frames.php`, `includes/fn/picture_clip.php`, the job's call in `includes/fn/picture_server_draw.php` (`pg_picture_tr_server_draw_row()`, `pg_picture_tr_draw_due()`), the clip read and the video call of `includes/fn/ffmpeg.php`, the own writers of `includes/fn/anim_encode*.php`, the film's clip drawing in `includes/fn/image_draw.php`.
- Left out: `includes/fn/picture_translation.php` (the queue's query; another hunt's), `includes/fn/video_frame.php` (open PR #14768).

## What was fixed?
- A clip whose frames lie more than three seconds apart (a still with sound, a slideshow, an MP4 at 0.2 fps) made the whole row answer `clip` and wait for a panel: both reads (a quarter second and three seconds before the time) held no frame started at or before it, as an accurate seek drops the frame begun earlier. A last read from the source's start finds the frame the browser shows (`pg_picture_tr_clip_file()`, `core/picture-text-animation-clips.md`).

## What was read clean?
- The frames' set, the runs' budget and the samples, the job kept in `data/temp/picture_frames/` and read with `allowed_classes` false (the encoder's state is arrays and strings only), the stamp read at each run and before the keep, the kept failures, the sweep.
- The clip twin against `pg_image_editor_model.js` (`clipLayer()`, `clipAt()`, `clipSound()`, `clipFramesAt()`) and the export's `soundsMore()`; the sound list against `soundList()` (a non-root address waits for a panel by the recorded rule).
- With the host's ffmpeg 6.1: clip reads of a 25 fps MP4 and a 2 fps WebM at their start, middle and end pick the frame `videoSeek()` shows; a video's mix with a sound started at 1 s and a fade-in is silent before it and ramps as the plan says, in MP4 and WebM.

## What was seen and left?
- The four reads kept are shared by every clip of a row: a frame with more than four clips at once reads each again at every frame. Slower, never a wrong picture; left as is.
- `pg_picture_tr_frames_sweep()` and `pg_picture_tr_frames_clear()` cast `glob()` to an array: a `false` answer would name the root folder. PHP on Linux answers an empty array for a missing folder; no host was seen answering `false`.

## What was not run?
- Imagick is not loaded here: the paint of a clip's frame and a whole row through `pg_picture_tr_frames_row()` with a database were not run; the fix is tried by a stand-in ffmpeg in `tests/picture_server_frames_test.php` and by real reads of a 0.2 fps MP4.
