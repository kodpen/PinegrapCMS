---
name: video-frame-upload-warning
description: The codec warning after a File Manager upload of an MP4, WebM or MOV (#14746): facts read once within 5 s, the codecs browsers play, the warning in the answer and on the file's line, never a refusal
module: video_frame
---

## What does an upload of a video answer?
- Owner (2026-12-09, `workflow/decisions-made-product-196.md`): a video whose codec browsers do not play gets a warning at upload. Since #14746; the whole feature: `video-frame.md`.
- File Manager upload (`pg_explorer_handle_upload()`, `includes/explorer/handle_upload.php`): after the `files` row is written, `pg_video_upload_warning()` reads the facts of an `.mp4`, `.m4v` or `.webm`. A warning goes into the answer as `warning`; the answer is `success` either way. Never a refusal: the file is kept and listed.
- Only the File Manager's upload window and a drop onto it. The `upload_files` and `cloud_pick` actions, the picker's Upload and the Workspace do not read it.

- A `.mov` is read too since #18889: an iPhone saves its film as HEVC in one, and it was the one kind nothing was said of. It gets no frame, so its facts are read alone under an encode slot and kept nowhere.

## When are the facts read?
- Only where `pg_video_list_frames()` says so (`pg_ffmpeg_can()['clips']`, the kept probe); without ffmpeg nothing is read and nothing said.
- `pg_video_facts_state()` (`video-frame-facts.md`): ffmpeg `-i` alone within the clip read's limit (5 s), under the facts' lock and an encode slot. A timeout, a failed read, a busy slot: no warning. The facts are kept as `video-<signature>.json`, so the first listing already has the length. No frame is made in the upload's request.

## Which codecs pass?
- `pg_video_browser_codecs()`: video `h264`, `vp8`, `vp9`, `av1`; sound `aac`, `mp3`, `opus`, `vorbis`, `flac` (ffmpeg's names). FLAC was added by a bug hunt (#14767): Chrome, Edge, Firefox and Safari play it in MP4 and WebM, and it was warned of. No sound passes.
- `pg_video_codec_warning()`: a video codec outside the list: "Most browsers cannot play this video ({codec}). Save it as an H.264 MP4 or a WebM.", `{codec}` the name in capitals (HEVC), with the sound's after a comma when that is wrong too. The sound alone: "Most browsers cannot play this video's sound ({codec})."

## How is it drawn?
- `uploadEntries()` (`view_folders.php`) keeps each answer's `warning` with the file's stored name. The closing toast is then a sticky amber (`tone: 'warning'`) one: the count (and the renamed sentence), then one line per warned file: `bi-exclamation-triangle`, the name in bold, the sentence. Without a warning the toast is as before.

## Tests?
- `tests/video_frame_test.php`: the codec lists and sentences, a non-video never read, the answer's order (written before read), and where ffmpeg is here a real H.264/AAC (none), HEVC and AC-3 MP4.

Related: video-frame-facts.md, video-frame-lists.md, ffmpeg-host.md
