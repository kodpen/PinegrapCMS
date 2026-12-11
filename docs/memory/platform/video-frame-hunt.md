---
name: video-frame-hunt
description: Bug hunt of the video frame (2026-12-11, #15049): frames lost to busy encode slots, a portrait tile's length pill, the picker's pill without a lock; what read clean on screen and in code
module: video_frame
---

## Which area was it?
- "Video frame": how the panel shows a video (`video-frame.md`): `includes/fn/video_frame.php`, its rule block in `assets/css/backend.src.css`, the File Manager, the picker, a video in a Workspace message, the codec warning after an upload. PR #15049.

## What was fixed?
- A folder of new videos opened on a server that runs requests side by side (PHP-FPM) showed most of them as file icons: the list asks six frames at once, two encode slots answered and the rest got 503, which an `img` takes as an error. `get_file.php` now calls `pg_video_frame_waited()`, which waits up to 8 s for a slot (`video-frame-facts.md`). The PHP built-in server runs one request at a time and never showed it; `PHP_CLI_SERVER_WORKERS=8` does.
- File Manager: a portrait video's frame was drawn at its own narrow width, the length pill half off its left edge and the play mark over most of it; the frame now spans the tile and is cut to it (`video-frame-lists.md`).
- Picker: the length pill kept the lock's place (2rem from the corner) on every public file; it sits in the corner and moves left only beside a lock (`has-lock`).

## What was read and found clean?
- On the sandbox at 1440 and 390 px, light and dark, with a landscape, a portrait, a turned (display matrix), a 63-minute, an MPEG-4/AC-3, a WebM, a cut-short MP4, an empty and a random-bytes `.mp4`, an `.MP4` and the longest name: File Manager grid (four tile sizes), list and details panel; the upload window's sticky codec warning and renamed names; the picker's grid and list (Workspace paperclip, kind `file`); the Workspace message card, group tile, "+N" and Files tab.
- In code: the facts parser, frame time and height, the demuxer gate, the cache's lock, `.try` and `.skip`, the sweep, the label and spoken length, the picker field's thumb, the Workspace frame's error swap, the object store's 404.

## What is left?
- At the small tile size (62 px high) the length pill touches the play mark's lower edge; not changed.
- The picker's list view reads the length as "0:42" (no spoken "Length: …" as the File Manager's list has).
- A headless Chromium in a POSIX locale drops a file with a non-ASCII name from `setInputFiles()`: a script uploads such a file as a buffer, not a path.
