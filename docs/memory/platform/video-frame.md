---
name: video-frame
description: What the host's ffmpeg adds to a video (#14731-#14746): its frame and length in Files, the pickers, the canvas and Workspace messages, a poster that follows the language, the codec warning at upload
module: video_frame
---

## What does a video get from the host's ffmpeg?
- Owner (2026-12-09, `workflow/decisions-made-product-196.md`): four things, all of them only where ffmpeg reads clips (`pg_ffmpeg_can()['clips']`, `ffmpeg-host.md`). A host without it draws the file icon and the player as before.
- An MP4, M4V or WebM only, named by its first bytes; no column, no table: frames and facts sit in the derivative cache.

## Where is each part, and which PR built it?
- The frame and the facts (#14731): `?w=<width>&f=webp` on the video's own address, answered by `get_file.php`; length, size and codecs kept as `video-<signature>.json`. Detail: `video-frame-facts.md`.
- Files, the pickers and the Artifact Canvas's Video list (#14733): the frame with a play mark and the length pill; the list view's Size column "12 MB · 0:42"; the details panel's "Duration" and "Size in pixels". Detail: `video-frame-lists.md`.
- A video in a Workspace message (#14734): the message file card, a group's tile and the Files tab, the frame at 320 px after the channel file gate; a click plays the video in place. Detail: `workspace/workspace-file-video-frame.md`.
- The poster that follows the language (#14735): the designer's Video panel switch "Use a frame of the video" (poster `<file>?w=1440&f=webp`); the page pass swaps that poster with the language's copy. Detail: `designer/designer-video-item.md`, `core/picture-text-translation-page-video.md`.
- The codec warning (#14746): a File Manager upload of a video reads its facts within 5 s; a codec browsers do not play gives a sticky amber toast line, never a refusal. Detail: `video-frame-upload-warning.md`.

## When is a frame made, and what costs it?
- On the first request for it, after the session and the database are closed, under the derivative's lock and an encode slot; never in an upload's request. The upload reads only the facts.
- A list never starts ffmpeg: it asks for a frame only where the kept probe says clips, and draws the length only from facts already kept. A video that came another way than a File Manager upload shows its length from the listing after its first frame.
- The frame is at 1 s, or a tenth of the length under 10 s; never the first, often black.
- No ffmpeg, a failed or timed-out read: 404 `no-store` with a `.skip`; a busy lock or every encode slot taken: a wait of up to 8 s, then 503 (`video-frame-facts.md`). Never the video's bytes to an `img`. ERP documents and form or comment uploads get no frame.

## What was left out?
- A smaller copy of an uploaded video, a GIF turned into a video, a frame picked by hand, a path to ffmpeg set by hand, ffprobe (`workflow/decisions-made-product-196.md`).

## Tests?
- `tests/video_frame_test.php`, `tests/workspace_video_frame_test.php`, `tests/designer_video_item_test.php`, `tests/picture_translation_page_test.php`.

Related: video-frame-facts.md, video-frame-lists.md, video-frame-upload-warning.md, ffmpeg-host.md, image-derivatives.md
