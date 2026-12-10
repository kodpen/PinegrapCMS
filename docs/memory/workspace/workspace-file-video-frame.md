---
name: workspace-file-video-frame
description: A video in a Workspace message (#14734): its frame, play mark and length on the message file card, a group's tile and the Files tab; the 320 px frame after the channel file gate
module: video_frame
---

## What does a channel's MP4 or WebM look like?
- Where the server reads frames, the message file card draws the video's frame (cut to a 16 / 9 box, `.ws-media-frame`) with a play mark in a round dark scrim in the middle and the length as a dark pill at the lower right ("0:42", "1:03:20"; a length of 1-499 ms reads "0:01" and "Length: 1 second", as the PHP twins `pg_video_length_label()` / `pg_video_length_spoken()` do, fixed in #14777); the bar with the name, Preview and Download stays under it.
- A click on the frame puts today's player in its place and plays it, focused. The channel loads no video bytes until then (`preload` none).
- A group's tile (`groupTile()`, files sent together) draws the frame with the same marks; under "+N" the frame alone.
- The Files tab's Videos draw the frame with the play mark in each tile; the length stands in the caption after the time.
- Owner (2026-12-09, `workflow/decisions-made-product-196.md`); the whole feature: `platform/video-frame.md`.

## When is it drawn as before?
- No frame without ffmpeg's clip read (`pg_ffmpeg_can()['clips']`, `platform/ffmpeg-host.md`), for a .mov or .ogv, and when the frame answers 404 (a broken file, the object store with no local copy): the card keeps its player, the tile and the Files tab the browser's own still. A failed frame is swapped back on its `error`.
- The length is drawn only once the frame's facts are kept, so a video seen for the first time shows it from the next load or sync.

## What does the payload carry?
- `file.frame`: `ws_file_frame_url()` (`includes/workspace/files.php`, pure): the video's address with `?w=320&f=webp`; '' for another file, an address with `w`/`f`, or where `ws_file_frames_read()` (the probe, once a request) says no.
- `file.length`: ms from `ws_file_video_length()`, which reads the kept facts by `pg_video_facts_kept()` (`includes/fn/video_frame.php`) and never starts ffmpeg; 0 until a frame was made. Only a local file: a list never fetches a stored file (`workspace-files-object-storage.md`).

## Who gets the frame?
- `get_file.php` answers `?f=webp` on a Workspace MP4 or WebM after the channel file gate (`workspace-file-address-gate.md`) let this person open the video, keyed by the files id, at 320 px whatever `w` asks, sent `private`, as a channel picture's 320 px copy. A 404 or 503 is `no-store` (`platform/video-frame-facts.md`).

## What is read aloud?
- The frame's `alt` is empty. The card's button reads "Play {name} · Length: 42 seconds", a tile its name and length; the pill's clock is hidden and "Length: …" is read (`videoLengthSpoken()`).

## Tests?
- `tests/workspace_video_frame_test.php`: the address, the kept facts, the payload and the gate's order, the clock and spoken length under node.
