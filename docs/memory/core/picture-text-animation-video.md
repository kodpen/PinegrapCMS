---
name: picture-text-animation-video
description: A translated MP4 or WebM made by the translation job through the host's ffmpeg (PS4, #14715): PNG frames over runs, the encoding run, the sound and its files, what waits
module: picture_server_frames
---

## When does the server make a video's copy?
- Owner (2026-12-09, `workflow/decisions-made-product-195.md`): where the host's ffmpeg makes the format (`pg_ffmpeg_can()`, `platform/ffmpeg-host.md`); else the row answers `encoder` and waits for an open panel, as before.
- The job passes `'video'` to `pg_picture_tr_queue_sql()` only where ffmpeg makes MP4 or WebM, so `.mp4` and `.webm` rows are read; elsewhere they are not.

## What is the copy?
- `pg_picture_tr_frames_set()` twins the editor for a video too: even sides rounded down (`M.animSize(…, even)`), `bitrate` as `M.animBitrate()`, `sound` (`save.sound` not false), `ms` the timeline. Fixture `tests/fixtures/picture_language/frames.json`, PHP and Node.
- The frames are painted as a GIF's are (`picture-text-animation-server.md`), then flattened over white, as the editor's video writer does, and kept as `f00000.png`… in the row's `data/temp/picture_frames/` folder (`pg_picture_tr_frames_png()`). No samples.
- A run ends after its frames; the run after the last frame checks that every `f00000.png`… is still in the folder (`pg_picture_tr_frames_complete()`, #16970: ffmpeg's numbered input stops at the first gap, so a clean-up of data/temp made a shorter video), paints them again from the start if one is gone, else only hands the folder and the sounds to ffmpeg, which has its own 60 s, then the stamp is read again and the file kept with the format's extension (`pg_picture_tr_frames_keep()`).

## Which sound goes in?
- `pg_picture_tr_mix_plan()` twins `M.soundList()` and `M.mixPlan()` (fixture `mix.json`, PHP and Node). Its corners become ffmpeg's ramps.
- A sound is read only from its `fileId`'s files row in the animation's own folder, whose name ends in a sound the editor takes (mp3, m4a, aac, wav, ogg, oga, opus) or a video (mp4, m4v, webm: a clip's own sound, a detached one), through `pg_file_local_copy()` and the demuxer its bytes name (`pg_ffmpeg_input_format()`, since #14719).
- A clip's own sound follows the document's (`picture-text-animation-clips.md`); more than 20 heard sounds wait for a panel. Any other sound, or an address that is not a root path, leaves the row (`sound`) for a panel, whose reader may hear it. The job has no user, as a picture layer's files wait for the same reason.

## What happens when ffmpeg fails?
- A failed or timed out run is kept in the job (`failed`): the row answers `ffmpeg` at each run without painting again, until its stamp changes or the folder is swept a day later (`pg_picture_tr_frames_sweep()`).

## What waits for a panel?
- No ffmpeg or its encoders (`encoder`), a sound not read (`sound`), more frames than `pg_image_draw_frames_fit()` takes (450: 15 s at 30 fps), a clip ffmpeg does not read (`clip`, `picture-text-animation-clips.md`), anything a GIF's copy leaves.

## Tests?
- `tests/picture_server_frames_test.php` (the set, a video's runs with no samples and the kept failure), `tests/ffmpeg_test.php` (the mix twin, the call). The whole row with Imagick was not run here.
