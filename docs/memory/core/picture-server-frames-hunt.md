---
name: picture-server-frames-hunt
description: Bug hunt of the server-made translated animations and the host's ffmpeg (picture_server_frames.php, ffmpeg.php): what was fixed, what read clean, what was left
module: picture_server_frames
---

## What did the hunt read?
- `includes/fn/picture_server_frames.php` and `includes/fn/ffmpeg.php`, with `anim_encode.php`'s timing and repeat.

## What did it fix (#16970)?
- `pg_ffmpeg_run()` waited for ffmpeg's end with no limit once its output pipes closed (or `stream_select()` failed): `proc_close()` blocks. Now the end is awaited until the time limit, then the process is killed (`timeout`).
- Two runs of the translation job (the scheduler and a manager opening `translation_job.php`) worked on one row at once: both painted, both kept, and one could clear the folder under the other's ffmpeg. Now a per-row `flock()` (`pg_picture_tr_frames_lock()`); a held row answers `frames`.
- A video's frame missing from the folder (a clean-up of data/temp) made ffmpeg stop at the gap and a shorter video was kept. Now every frame is checked first (`pg_picture_tr_frames_complete()`) and the frames are painted again.

## What read clean?
- Shell use: `proc_open()` with an argument list, no shell; every path as `file:` behind `-protocol_whitelist`; the demuxer named by the bytes; no language code or name reaches ffmpeg but as a file path.
- The row's folder: built from an integer file id, a cleaned language code and the database's hash, so it never leaves `data/temp/picture_frames`; the job read with `allowed_classes` false and checked against the stamp, which holds the file id and the language.
- Frame timing and repeat: GIF delays carried as the editor's `delayAt()`, the loop count as `loopCount()`, APNG and WebP plays; a video's `-framerate`/`-r`, `-t` and the white flatten as the editor's video writer.
- A host without ffmpeg, or with one lacking a codec: the probe lists encoders and writes a fixture per format; a row of a format not made answers `encoder`.

## What was left?
- A video's 60 s encode is not capped by the process's time left (`pg_cron_time_left()`): a host runner that kills PHP sooner leaves ffmpeg's `picture-language.*.tmp` in the files folder. Not fixed here: the limit is part of the video decision (`picture-text-animation-video.md`).
- A clip's frames are read at the clip box's size with no file size limit; the box is set by `image_draw.php`, outside this hunt.
