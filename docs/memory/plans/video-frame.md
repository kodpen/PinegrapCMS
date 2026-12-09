---
name: video-frame
description: Plan (owner 2026-12-09): a video's own frame and length from the host's ffmpeg in Files, the pickers and the Workspace; a poster that follows the language; a codec warning at upload
---

## What is it for?
- Owner (2026-12-09, `workflow/decisions-made-product-196.md`): four things the host's ffmpeg adds to a video. A host without ffmpeg changes nothing.
- Read first: `platform/ffmpeg-host.md`, `platform/image-derivatives.md`, `platform/image-panel-thumbnails.md`, `core/picture-text-animation-clips.md` (the frame read).

## What does every step keep?
- No schema change. Only the call of `includes/fn/ffmpeg.php` (`pg_ffmpeg_run()`, its whitelist and limits); only MP4 and WebM named by their bytes.
- A frame is asked as `<video address>?w=<width>&f=webp` and kept in `cache/img/<key>/` as `<width>-<signature>.webp`; the facts (length in ms, width, height, video and sound codec) as `video-<signature>.json` beside it. Signature: recipe, the source's mtime and size.
- The frame is the one at 1 s, or at a tenth of the length when the video is shorter than 10 s; never the first, often black.
- Made on the first request under the picture derivative's lock and encode slots, session and database closed; never in an upload's request. The original's access checks hold; the files that get no picture derivative get no frame.
- With no ffmpeg, a failed or a timed-out read: 404 with `no-store` and a `.skip`, never the video's bytes to an `img`. A list asks for a frame only where `pg_ffmpeg_can()` says `clips`, and draws the file icon when the picture fails.
- Screens: `plans/video-frame-screens.md`. Each screen step opens its screen on a sandbox with ffmpeg and without it.

## Which steps?
Claim as `[plan:video-frame] <id> — <topic>`. VF1 first; then VF2, VF3 and VF4 at the same time; VF5 shares the File Manager with VF2.

- VF1 (M) The frame and the facts. New `includes/fn/video_frame.php`: `pg_video_facts_from()` (pure, from ffmpeg's `-i` text), `pg_video_facts($path, $key)`, `pg_video_frame($path, $key, $width)`; `get_file.php` answers the frame for a Files video; the sweep and the purge of the derivative cache take the new names. Tests on the parser, the frame time, the names, a real MP4 and WebM where ffmpeg is here. No caller on a screen yet.

- VF2 (M) After VF1: Files, the pickers and the Artifact Canvas chooser. `pg_image_panel_thumb_url()` and `thumbUrl()` take a video; File Manager tiles and list, the picker (`pg_picker_file_details()`), the canvas's `video_files`; the length on each.

- VF3 (M) After VF1: a video in a Workspace message. The message file card and the Files tab draw the frame and the length through the channel files' own gate (`workspace/workspace-file-overview.md`), the key the Workspace file's.

- VF4 (M) After VF1: the poster that follows the language. The designer's video options offer "Use a frame of the video" (poster = the video's address with `?w=1440&f=webp`); the page pass swaps a `poster` naming a site MP4 or WebM as a video, `w` and `f` kept (`core/picture-text-translation-page-video.md`).

- VF5 (S) After VF2: the codec warning. After a File Manager upload of an MP4 or WebM the facts are read (5 s; a timeout says nothing); a video codec outside H.264, VP8, VP9, AV1 or a sound codec outside AAC, MP3, Opus, Vorbis adds a warning to the upload's answer. Never a refusal.

- VF6 (S) After VF3, VF4 and VF5: close-out. `platform/video-frame.md` and the files above corrected, the pinegrap.com pages to write named in the PR body, this plan and its screens file deleted.

## What stays out?
- A smaller copy of an uploaded video, a GIF turned into a video, a frame picked by hand, a path to ffmpeg set by hand, ffprobe.
