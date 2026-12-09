---
name: picture-text-animation-steps-server
description: Plan picture-text-animation, the server's steps PS1 to PS6: the motion's twin, frames in a job that goes on, own GIF, APNG and WebP encoders, the host's ffmpeg for MP4 and WebM, video clips, close-out
---

## What binds the server's steps?
- Owner (2026-12-09, `workflow/decisions-made-product-195.md`): own code for GIF, APNG and WebP on every host; the host's ffmpeg for MP4 and WebM where it is installed; else an open panel.
- As a still's (`core/picture-text-auto-server.md`): the server makes only a document its verdict passes whole, user 0, the stamp read again before the keep; a row it leaves waits for a panel.
- Each twin runs the browser's fixtures under PHP and Node; a change to one side changes the other.

## PS1 (L): the motion's twin
- `M.motionAt()` in PHP, pure: presets and their spans, keyframes (`M.keyAt()`), a group's keys (`l.gfx`), Attach to (`l.att`), scenes and their transitions over the whole timeline (`ui/image-editor-motion.md`, `image-editor-keyframes.md`, `image-editor-scenes-play.md`).
- A motion the twin does not hold makes the verdict leave the document to a browser. No frame is painted yet.

## PS2 (L): frames and the job
- `includes/fn/image_draw.php` paints one frame of a language's document at a time; `pg_image_draw_limits()` gets frames and frames times pixels.
- The translation job makes an animation over several runs: the frames kept under `data/temp` per row, each run inside the still's budget, the stamp read at every run, the folder cleared at the end, on a changed stamp and when stale.
- The copy is written by PS3's encoders; from here the server's job takes GIF, APNG and WebP: `pg_picture_tr_queue_sql()`'s switch (PA3) lets them in for it.

## PS3 (M): own encoders
- GIF, APNG and animated WebP written in PHP as `pg_image_editor_encode.js` writes them (`ui/image-editor-encode.md`): changed rectangles, loop counts, WebP frames encoded by the image library and put together by own code.
- Pure, with tests on the bytes; no caller yet.

## PS4 (M): the host's ffmpeg
- A probe as `pg_image_draw_can()`: `proc_open` allowed, a binary found, the encoders an MP4 and a WebM need; kept in `data/temp`, shown on System Status. Never shipped, never fetched; a host without it changes nothing.
- Called without a shell, arguments as a list, reading only files the step names (`-protocol_whitelist file,pipe`), with time and size limits. The sound follows the mix plan (`ui/image-editor-mix.md`).
- A path set by hand, if one is needed, is asked of the architect before any setting is added.

## PS5 (L): video clips
- A clip layer's frame of each moment read through ffmpeg (source in and out, speed), its effects and transition (`ui/image-editor-clip-effects.md`), layers over a video. Only files of the row's own folder rights.
- Without ffmpeg a document with a clip waits for a panel.

## PS6 (S): close-out
- System Status and the Pictures group's notes say what the server makes on this host; memory files for the twin, the job, the encoders and the engine; `ui/image-editor-animation.md` says where an outside engine is allowed.
- Owner: "yol üstünde video ile hangi yetenekleri de katarız göz atarız": the step lists what the engine would also give (a video's poster and length in Files, a smaller copy of an upload) for the architect to bring to him. It builds none.
- Deletes the plan's last files.
