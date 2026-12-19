---
name: ffmpeg-host
description: The host's ffmpeg (includes/fn/ffmpeg.php, PS4 #14715): where it is found, the call without a shell, the file,pipe whitelist, time and size limits, the probe kept in data/temp, the System Status line
module: ffmpeg
---

## What is it for?
- Owner (2026-12-09, `workflow/decisions-made-product-195.md`): a translated MP4 or WebM copy is made by the host's ffmpeg where it is installed, else by an open panel. It is never shipped or fetched; a host without it changes nothing.
- Only the translation job uses it: its video copies (`core/picture-text-animation-video.md`) and a clip layer's frames in any animation's copy (`core/picture-text-animation-clips.md`, #14719).

## Where is it found?
- `pg_ffmpeg_binary()`: PATH's folders (full paths only), then `/usr/bin`, `/usr/local/bin`, `/opt/homebrew/bin`, `/opt/local/bin`, `/snap/bin`; `ffmpeg.exe` on PATH on Windows. `is_file()` and `is_executable()` silenced, as open_basedir may warn.
- No setting for a path set by hand. If one is needed, the step asks the architect before any setting is added.

## How is it called?
- `pg_ffmpeg_run()`: `proc_open()` with the command as an argument list, never a shell; so only on PHP 7.4 and later, and only while `proc_open`, `proc_get_status`, `proc_terminate`, `proc_close`, `stream_select` are not disabled (`pg_ffmpeg_allowed()`).
- Stdin closed; stdout and stderr read without blocking, each kept to 64 KB; past its time the process is killed (signal 9) and the answer is `timeout`. One that closes its output and runs on is killed at the limit too (#16970).
- `pg_ffmpeg_video_args()` puts `-protocol_whitelist file,pipe` before every `-i` and writes every path as `file:`, so no name is read as another protocol. Inputs are only the row's numbered frames (`f%05d.png`, image2 `sequence`) and the sounds' files.
- Every file input gets `-f` and the demuxer its bytes name (`pg_ffmpeg_input_format()`, #14719), never a guessed one: a playlist or concat list could name other files.
- Limits (`pg_ffmpeg_limits()`): 60 s per encode, 20 s per probe call, 8 s and 30 frames per clip read, `-fs` 256 MB and a written file at that size refused, 20 sounds. `-threads 2`.
- `pg_ffmpeg_video()` checks the result's bytes with `pg_image_editor_animation_type()`; a wrong one is deleted.

## Which codecs?
- As the editor's writers (`ui/image-editor-video-export.md`, `ui/image-editor-mix.md`): MP4 is `libx264` Constrained Baseline, `+faststart`, with `aac`; WebM is `libvpx-vp9` (realtime, cpu-used 8) with `libopus`. yuv420p, a key frame every 2 s, the editor's bit rate; sound 48 kHz stereo at 128 kbit/s.
- The mix: each sound cut with `-ss`/`-t`, its gain corners as a `volume` expression of straight ramps (`pg_ffmpeg_gain_expr()`), placed with `adelay`, padded and trimmed to the length, then `amix` with `volume=<count>`, so the sounds are summed as the browser's OfflineAudioContext sums them.

## What does the probe say?
- `pg_ffmpeg_can()`: `mp4`, `webm`, `clips`, `engine` (the version line), `binary`. The probe reads `-version` and `-encoders`, then writes a two-frame 16 x 16 fixture with a tone as MP4 and WebM through `pg_ffmpeg_video()` itself; a format whose encoders are not listed is not tried. `clips`: the first file read back by `pg_ffmpeg_clip_read()` (`core/picture-text-animation-clips.md`).
- Kept in `data/temp/ffmpeg.json` per binary path, size, time and PHP version (`2|` since #14719: probed again for `clips`); the fixture's folder `data/temp/ffmpeg_probe_*` is removed. About 0.4 s with ffmpeg 6.1.
- System Status, row Canvas Drawing, while a target language is on: Animations, Videos and Video clips lines (Drawn by the server; else Left to browsers) and the ffmpeg version line under the Imagick engine (`core/picture-text-server-makes.md`).

## Tests?
- `tests/ffmpeg_test.php`: candidates, the encoders list, gain ramps, the argument list, a stand-in shell script (arguments as given, no shell, the kill at the limit, the probe's list), the mix twin, and a real MP4 and WebM with two sounds where ffmpeg is installed (not in CI).
