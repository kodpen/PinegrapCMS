---
name: workspace-voice-length-cap
description: How the 5-minute voice cap (owner 5b) is held when a recording is sent to transcription: the container header's length (ws_voice_length_seconds()), then the 6 MB byte cap (#17090)
---

## How is the 5-minute cap held at the transcription call?
- `ws_voice_run()` refuses a file over `WS_VOICE_MAX_BYTES` (6 MB), then, once the bytes read as a sound, reads the length from the container header: `ws_voice_length_seconds()`. Over `WS_VOICE_MAX_SECONDS` + 1 s (`ws_voice_length_over_cap()`) the row is `skipped` with "Recordings longer than {var:1} minutes are not sent.", the same text as the byte cap.
- An unknown length (null) is left to the byte cap.

## Why read the header and not only the bytes? (#17090)
- An API upload named `voice-….ogg` / `.mp3` sends no measured length (`duration_ms` 0), and 6 MB of Opus at 16–32 kbit/s is 25–50 minutes: such a file was transcribed and paid for.

## Which containers give a length?
- WAV: data chunk by the fmt chunk's byte rate (a streamed size of 0 or past the end counts the rest).
- MP3: after an ID3v2 tag, the first frame's Xing/Info or VBRI frame count; else the size (less an ID3v1 tag) by the first frame's bit rate.
- Ogg: the last page with a granule (not -1), Opus at 48 kHz less the OpusHead pre-skip, Vorbis at its own rate. Other Ogg codecs: unknown.
- WebM/Matroska: Info's Duration by TimecodeScale (1 ms default). The browser recorder's WebM is written live without a Duration: unknown, and the recorder holds its own cap.
- MP4/M4A: `mvhd` duration by its timescale. AAC (ADTS) and anything else: unknown.

## Where is it tested?
- `tests/workspace_voice_length_test.php` (built files of each kind; the check before `ws_voice_call()`). `tests/workspace_voice_hunt_test.php` runs `ws_voice_run()` with the readers copied in: a new reader called from it goes into that test's function list.
