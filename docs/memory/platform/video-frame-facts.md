---
name: video-frame-facts
description: A video's frame and facts (length, size, codecs) by the host's ffmpeg (VF1, #14731): ?w=&f=webp on an MP4 or WebM in Files, data/cache/img, 404 without ffmpeg
module: video_frame
---

## What is it for?
- Owner (2026-12-09, `workflow/decisions-made-product-196.md`): a video's cover frame and length in Files, the pickers and the Workspace; plan `plans/video-frame.md`. VF1 (#14731) built the reader and the address; the Workspace asks for it (#14734). Upload read: `video-frame-upload-warning.md`.

## How is a frame asked for?
- On the video's own address: `/clip.mp4?w=320&f=webp` (`pg_video_frame_request()`: `f=webp` is required, `w` optional, 0 = the video's own width). A width alone, or `f=avif`, sends the video as before.
- Only `.mp4`, `.m4v`, `.webm` whose first bytes are MP4 (`mov`) or WebM (`matroska`) (`pg_video_demuxer()`); anything else never reaches ffmpeg.
- `get_file.php` answers it after every access check and after the session and DB connection are closed. ERP documents and form or comment attachments get no frame. A Workspace video: `workspace/workspace-file-video-frame.md`. `?f=original` sends the video.
- A width rounds up to the derivative widths, never above the video's width (`pg_image_derivative_width()`, `image-derivatives.md`).

## What is answered when there is none?
- No ffmpeg, a failed or timed-out read, bytes no demuxer reads: 404 with `Cache-Control: no-store`, empty body. Never the video's bytes to an `img`.
- Another request holds the lock, every encode slot is taken, or the folder cannot be written: 503, `Retry-After: 2`, `no-store`.
- A stored video with no local copy (object store) answers 404 instead of the redirect.

## Where is it kept?
- `data/cache/img/<file id>/`: the frame `<width>-<signature>.webp`, the facts `video-<signature>.json` (`ms` (0 when the file names no length), `width`, `height` as shown, `video`, `audio` codec names, `audio` '' without sound).
- Signature (`pg_video_signature()`): md5 of recipe `video1`, the source's mtime and size, 12 hex. A replaced video gets new names; the next frame of a width prunes the old one.

## How is it made?
- `pg_video_facts($path, $key)`: ffmpeg `-i` alone (`pg_video_facts_args()`), its text read by `pg_video_facts_from()` (pure): Duration, the first video stream that is not an `(attached pic)`, its size turned by a display matrix or `rotate` tag of ±90°, the first audio stream.
- `pg_video_frame($path, $key, $width)`: facts first, then one frame as PNG at the width (`pg_video_frame_args()`, `scale=<w>:-1`), encoded to WebP (quality 82) by `pg_process_image_file()`. ffmpeg turns the frame upright itself.
- Frame time (`pg_video_frame_time()`): 1 s; a tenth of the length under 10 s; 1 s when no length is named (a browser-recorded WebM), read again at 0 when that gives none.
- Each under its own `<name>.lock` and an encode slot (`pg_image_encode_slot_take()`), with `<name>.try` as a picture's; a failed or timed-out read leaves `<name>.skip`. No ffmpeg or no WebP writer leaves none (server state).
- Only through `includes/fn/ffmpeg.php`: `pg_ffmpeg_run()`, `-protocol_whitelist file`, `-f` the demuxer, `file:` paths, the clip read's time limit (`pg_ffmpeg_limits()['clip']`). `pg_ffmpeg_can()` is not called here (no probe in a visitor's request).

## How are they swept and purged?
- The daily sweep's `pg_image_derivative_stale_entries()` hands a folder whose file is `.mp4`/`.m4v`/`.webm` to `pg_video_cache_stale()`: frames and facts of another signature and their `.skip`/`.try` go, a `.lock`/`.tmp*` older than an hour goes, a gone file takes the folder (`image-derivative-upkeep.md`).
- Clear caches renames the whole `cache/img` folder, frames and facts with it.

## Tests?
- `tests/video_frame_test.php`: the parser (MP4, WebM without length, cover picture, turned, no video), the frame time, the request, names, the argument lists, the sweep and purge, and where ffmpeg and a WebP writer are here a real MP4 and WebM (facts, frame size, nothing left behind, cache hit), a turned MP4, a broken MP4 left with its `.skip`.
