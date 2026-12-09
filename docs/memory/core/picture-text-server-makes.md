---
name: picture-text-server-makes
description: What the server makes of a translated picture on this host (#14726): pg_picture_tr_server_makes(), the System Status rows Animations, Videos and Video clips, the Pictures group's note
module: picture_server_frames
---

## Where is it read?
- `pg_picture_tr_server_makes_from($can, $formats, $ffmpeg)` (pure, `includes/fn/picture_server_frames.php`) over `pg_image_draw_can()`, `pg_anim_encode_formats()` and `pg_ffmpeg_can()`; `pg_picture_tr_server_makes()` reads the kept probes. Answers `stills`, `animations` (GIF, APNG, WebP), `videos` (MP4, WebM), `clips`.
- Nothing while drawing is Paused or Off (no shapes or no text), as `pg_picture_tr_draw_due()` draws nothing then. GIF on every host; APNG with zlib; WebP with GD's WebP (`ui/image-editor-encode-server.md`); MP4, WebM and clips by the host's ffmpeg (`platform/ffmpeg-host.md`).
- A format it names can still wait for a panel for a row's own reasons: a sticker, a sound not read, more than 450 frames (`picture-text-animation-server.md`, `picture-text-animation-video.md`).

## What does System Status show?
- Row Canvas Drawing, On, with a target language: after the parts and the Imagick line, Animations (the formats made, else "GIF, APNG, WebP"), Videos (else "MP4, WebM") and Video clips, each Drawn by the server (green) or Left to browsers (grey), then ffmpeg's version line. Before #14726 only Videos was listed.

## What does the Pictures group's note say?
- On `translations.php?group=pictures` its last sentence follows the host (`pg_picture_tr_server_note()`): "On this server an animation or a video saved as {formats} is made by the server too, with nobody in the panel; the others by an open panel, a long one only on "Draw the waiting pictures"."
- Where the server makes none: "An animation or a video is made by an open panel too; a long one only on "Draw the waiting pictures"." (written by #14709).
- The probes run once per PHP, Imagick or ffmpeg build and are kept in `data/temp`; the first view after a change pays for them (about 0.4 s for ffmpeg).

## Tests?
- `tests/picture_server_frames_test.php` (`test_picture_frames_server_makes`): the formats, paused, no text, both sentences. `picture_translation_group_test.php` and `picture_auto_test.php` check that the screen prints the note.
