---
name: picture-text-animation-clips
description: A clip layer in a translated animation the server makes (PS5, #14719): frames read by the host's ffmpeg from the animation's own folder, effects, frame, transition and sound as the browser's
module: picture_clip
---

## When does the server draw a clip?
- Since #14719: in any animation's copy (GIF, APNG, WebP, MP4, WebM) where the host's ffmpeg reads clips (`pg_ffmpeg_can()['clips']`, `platform/ffmpeg-host.md`).
- Without it, a document with a visible clip in any scene answers `clip` in `pg_picture_tr_frames_row()` and waits for an open panel, the mark kept. The queue's query still lists the row: it cannot see the layers.

## Which files may a clip be read from?
- Only its `fileId`'s files row in the animation's own folder, named `.mp4`, `.m4v` or `.webm`, whose bytes are MP4 or WebM (`pg_picture_tr_clip_sources()`, `pg_picture_tr_frames_file()`), its `src` a root path. Anything else waits for a panel, whose reader's rights may reach it. The job has no user, as a sound's and a picture layer's rule.

## How is a frame read?
- `pg_picture_tr_clip_frame()` over `pg_picture_tr_clip_file()`: a run of at most 30 frames from a quarter second before the time asked, stretched to the box's pixels, kept as `k<n>-00000.png`… in the row's `data/temp/picture_frames/` folder and named in the job (`clips`), so later frames come from the same run. Four runs are kept.
- A source with few frames is read again from three seconds back, then from its start, so one whose frames lie further apart (a still with sound, a slideshow) shows the frame before, as the browser does.
- The call (`pg_ffmpeg_clip_args()`): `-protocol_whitelist file`, `-f` the demuxer, `-ss`/`-t` before the input, the picture only, `trim`, `scale`, `showinfo`, `-fps_mode passthrough` (`-vsync` before 5.1).
- The frame taken is the last one not after the time, as the editor's `videoSeek()`; times from ffmpeg's `showinfo`, so a frame may differ from a browser's by a few ms where the file starts late.
- A run that fails, times out (5 s) or writes other frames than it logged makes the job `failed: clip`: the row answers `clip` without painting until its stamp changes or the folder is swept a day later.

## How is it drawn?
- `pg_image_draw_film($doc, $can, $until, $clips)` keeps a clip as an entry of its place among the scene's layers; `pg_image_draw_film_clip()` draws it at the scene's own time, as `clipPaint()` in `paintMoving()`: the layer's motion, its angle, a transition's shift, scale, alpha and cut, a wipe before the motion moves it.
- Its look (`pg_image_draw_film_clip_look()`): the colour step, blur (Imagick's two-pass `blurImage()`, edges fading inward), vignette, corners, border inside the box (`ui/image-editor-clip-effects.md`, `image-editor-clip-over.md`).
- The frame time follows `clipFramesAt()` of the clip part: the scene's very end is asked as the ms before it.
- Speed, PHP 8.3 and ImageMagick 6.9: a 1200 x 630 clip under a moving square, 0.06 s a frame; with blur, vignette and colour 0.2 s.

## Which sound goes in?
- A heard clip's own sound (`pg_picture_clip_sounds()`, the export's `soundsMore()` over `M.clipSound()`) follows the document's sounds in `pg_picture_tr_mix_plan()`: unmuted, with a sound track, at 1×, every scene's from its start. Its file is the clip's own, read by the same rule.

## How are the twins kept equal?
- `includes/fn/picture_clip.php` twins the model's CLIP section (timing, rows, transitions, effects' numbers, frame, sounds). `tests/fixtures/picture_clip/clip.json` holds the browser's answers; `tests/picture_clip_test.php` runs them under PHP and Node. A change to one side changes the other and the fixture.

## Tests?
- `tests/picture_clip_test.php`, `tests/ffmpeg_test.php` (the read's arguments, a stand-in ffmpeg, a real MP4 and WebM read back), `tests/picture_server_frames_test.php` (the pick, the maps, the verdict, a clip painted under a square where Imagick and ffmpeg are here).
