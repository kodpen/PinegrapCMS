---
name: picture-text-animation-server
description: A translated GIF, APNG or WebP animation made by the server's translation job (#14711): the frames, the encoder kept between runs in data/temp, the stamp, what waits
module: picture_server_frames
---

## Which animations does the server make?
- Owner (2026-12-09, `workflow/decisions-made-product-195.md`): GIF, APNG and WebP by own code on every host. Since #14711 the translation job makes them; MP4 and WebM through the host's ffmpeg since #14715 (`picture-text-animation-video.md`). What it makes on this host: `picture-text-server-makes.md`.
- The job's query is `pg_picture_tr_queue_sql(…, 'server')`: a file whose newest version is an animation is listed only when its name ends in `.gif`, `.png` or `.webp`; with `'video'` (ffmpeg makes MP4 or WebM) `.mp4` and `.webm` too. The footer's tag still passes `false` (every animation left out).
- The row's format is read from the document's `animation.format`.

## How is a copy made?
- `pg_picture_tr_server_draw_row()` sends an animation's row to `pg_picture_tr_frames_row()` (`includes/fn/picture_server_frames.php`, loaded by `picture_server_draw.php`).
- Its frames: `pg_picture_tr_frames_set()` twins `animJob()`'s numbers: `M.animSize(M.saveSize(doc), edge)` (odd sides kept), `M.animFrames(M.sceneTotal(doc), fps)`, loop and dither of `M.languageAnimSet()`. Frame i is the moment i × 1000 / fps.
- The document: `pg_picture_tr_server_plan(..., $frames = true)` puts the words over the scenes (`picture-text-animation-language.md`), fits each scene, then `pg_image_draw_film()` checks every scene and lays each layer out on a tile (`platform/image-server-draw.md`).
- Encoded by the own writers (`ui/image-editor-encode-server.md`): the eight samples first (`pg_anim_encode_sample_picks()`), then every frame in order.

## How does a copy go over several runs?
- Each run gives the row one drawing's time (`pg_image_draw_limits()['seconds']`, 8), as a still's. `pg_picture_tr_frames_step()` starts a frame only while the slowest frame so far fits; a frame has its own 8 s.
- The job (stamp, started, count, next, sampled, the encoder array) is kept in `data/temp/picture_frames/<db hash>-<file id>-<language>/job.bin`, written with `serialize()` and read with `allowed_classes` false.
- One run per row (#16970): an `flock()` on `<folder>.lock` (`pg_picture_tr_frames_lock()`), as the scheduler and a manager's browser both run the job; a held row answers `frames`.
- A row in progress answers `frames` (counted as left, so the mark stays). The next run reads the stamp again; a changed stamp drops the folder and starts again.
- At the last frame the file is written, the stamp read once more (changed: `changed`, nothing kept), then kept by `pg_picture_tr_keep()` with user 0 and the animation's extension (`<stem>-<lang>.gif`), and the folder cleared.

## When is the folder cleared?
- Kept, refused (a plan's error, a paint, the encoder), on a changed stamp, and by `pg_picture_tr_frames_sweep()` at each run of `pg_picture_tr_draw_due()` once untouched for a day (`pg_picture_tr_frames_stale()`): a row drawn by a panel meanwhile, a deleted file. So does an unheld `.lock` as old.

## What waits for a panel?
- A save the server cannot read (`save`), a format with no writer on this host (`encoder`: WebP without GD's WebP), a video clip the host's ffmpeg does not read (`clip`, `picture-text-animation-clips.md`), more frames or pixels than `pg_image_draw_frames_fit()` takes (`frames`), a motion the twin does not hold or a stroke drawn on (`motion`), anything a still leaves (a sticker, an effect, a picture layer, a missing font).
- Speed, PHP 8.3: seven moving texts at 480 px paint about 0.12 s a frame; a 4 s GIF at 15 fps takes two runs.

## Tests?
- `tests/picture_server_frames_test.php`: the frames' numbers on `tests/fixtures/picture_language/frames.json` under PHP and Node, the limits, tiles, maps and wipe, the verdict, the server's plan over scenes, two runs ending in a GIF GD reads, the folders and the sweep, the switch, the paint where Imagick is loaded (not in CI).
