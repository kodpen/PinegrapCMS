---
name: bug-hunt-areas-video-upload-codec-warning
description: Bug hunt of 2026-12-10 on the codec warning after a File Manager upload of an MP4 or WebM (#14746): FLAC sound warned of though browsers play it; what read clean and what was left
module: video_frame
---

## What was read?
- The files #14746 changed: `pg_video_browser_codecs()`, `pg_video_codec_warning()`, `pg_video_upload_warning()` (`includes/fn/video_frame.php`), the answer in `pg_explorer_handle_upload()` (`includes/explorer/handle_upload.php`), the closing toast of `uploadEntries()` (`view_folders.php`), `tests/video_frame_test.php`, and `platform/video-frame-upload-warning.md`.
- Tried with this host's ffmpeg: an H.264 MP4 with FLAC, with MP3, and an H.264 High 10 MP4, to see the names ffmpeg's `-i` prints.

## What was fixed?
- FLAC sound: an MP4 or WebM with FLAC sound got "Most browsers cannot play this video's sound (FLAC)." at upload, though Chrome, Edge, Firefox and Safari play FLAC in both. Cause: `pg_video_browser_codecs()` listed only `aac`, `mp3`, `opus`, `vorbis`. Fix: `flac` added; test `test_video_codec_warning` (red first).

## What read clean?
- The answer is `success` with the file written and listed before the read; a non-video, a host without ffmpeg, a timeout or a busy slot say nothing.
- The toast escapes the count, the renamed names, each stored name and each sentence before drawing them as HTML; a renamed and warned file names its stored name.
- A cover picture (`attached pic`) is not taken for the video's codec; a file without sound passes.

## What was left, and why?
- An H.264 MP4 in a profile browsers do not decode (High 10, High 4:2:2, High 4:4:4 Predictive, which ffmpeg writes from an RGB source) passes as `h264`: the kept facts hold the codec's name, not its profile or pixel format. Reading those changes `pg_video_facts_from()` and the kept facts' recipe, the area of the `video-frame-facts` hunt (#14731's code); a widening of what the warning covers, not a wrong answer within it.
- `pg_ffmpeg_can()` may run its probe in the first upload's request after ffmpeg changes, before the 5 s read; it is the host probe's own behaviour (`platform/ffmpeg-host.md`), outside this area.

Related: docs/memory/platform/video-frame-upload-warning.md, docs/memory/workflow/bug-hunt.md
