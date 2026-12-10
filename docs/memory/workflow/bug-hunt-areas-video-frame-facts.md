---
name: bug-hunt-areas-video-frame-facts
description: Bug hunt of a video's frame and facts by the host's ffmpeg (2026-12-10): ?w=&f=webp in get_file.php, the facts parser, the frame read, the cache and sweep; two fixes, what read clean, what is left
module: video_frame
---

## Which area was it?
- "Video frame and facts" (#14731): `pg_video_frame_request()`, `pg_video_facts_from()`, `pg_video_facts_state()`, `pg_video_frame()`, the cache names and `pg_video_cache_stale()` in `includes/fn/video_frame.php`, and the frame branch of `get_file.php` (404 / 503, object store, Workspace 320 px).

## What was fixed?
- A video whose pixels are not square (a PAL DVD's 720x576 at SAR 16:15, HDV's 1440x1080 at 4:3) had its frame squeezed and its facts' width the stored one: `pg_video_facts_from()` widens the width by the SAR (bracketed or not) before the turn, and `pg_video_frame_args()` takes the height from `pg_video_frame_height()` (the shown ratio) instead of `scale=<w>:-1`.
- A video whose picture track ends before the frame time (a song under one cover picture, a clip of a few frames) got no frame and a lasting `.skip`, so Files drew a broken tile: when the first read writes no PNG and did not time out, the frame is read again at 0 for any length, not only for an unknown one.

## What was read and found clean?
- With this host's ffmpeg 6.1: a 10-bit H.264 MP4, a VP9 WebM with alpha, a piped VP8 WebM with no length under 1 s, an MP4 whose sound is stream 0, a turned MP4; facts and frames right, nothing left behind.
- The request (`f=webp` required, width rounding and cap), the object-store answers (copy served, redirect 404), the sweep's names (the PNG `.tmp<pid>png`, `pg_image_derivative_put()`'s `.tmp<pid>`), the 304 and the headers of a frame.

## What is left?
- Facts and frames already kept for a non-square video keep the old shape until the file changes: the recipe `video1` was not bumped, as the feature is not in a released version yet.
- `platform/video-frame-facts.md` still says `scale=<w>:-1` and the read at 0 only for an unknown length: it is held by open PR #14746, to be corrected after it lands.
- An MP4 whose first box is not `ftyp` (an old QuickTime-style file) is no video for `pg_video_demuxer()`: rare, left.
