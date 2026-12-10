---
name: bug-hunt-areas-anim-encode
description: Bug hunt of the server's animated picture writers (2026-12-10): GIF, APNG and animated WebP in anim_encode*.php; no fault found, what was decoded and read clean
---

## Which area was it?
- "Animated picture encoders": `includes/fn/anim_encode.php`, `anim_encode_gif.php`, `anim_encode_true.php` (`ui/image-editor-encode-server.md`), the twins of `assets/js/pg_image_editor_encode.js`, and their only caller's use in `picture_server_frames.php` (fps mode, fps of 1 or more).

## What was fixed?
- Nothing: no fault was found. The PR holds only this record.

## How was it checked?
- Files written by the PHP encoders were decoded by Python PIL (libwebp demux), GD and ffmpeg and compared pixel by pixel with the frames given.
- GIF: noise of 2, 3, 5, 16, 200 and 256 colours on 257 x 311 (many LZW table resets, code sizes 2 to 8) decodes the same in all three; with 200 or more colours only the palette's own approximation differs, identically in all three.
- GIF, APNG, WebP: a 301 x 203 animation with a change at the odd bottom-right edge, a repeated frame and a one-pixel change; see-through frames at 64 x 48. Frame counts, delays, merged durations, loop counts (GIF repeats, APNG and WebP plays), alpha and the changed rectangles come back right. APNG CRCs and fcTL/fdAT sequence 0..n checked; ffmpeg's APNG demuxer reads every frame.
- WebP colour differences seen on per-pixel noise come from lossy 4:2:0 chroma, not from the writer.

## What was read and found clean?
- LZW code-size growth and the clear at 4096 (same as the JS and as decoders expect), palette size, index 0 as the transparent entry, disposal 2 for see-through and 1 otherwise, the one-pixel frame for a GIF repeat.
- `pg_anim_encode_time()` against `delayAt()` / `msAt()`, the APNG hundredths fallback past 65535, the WebP even offsets and odd-length chunk padding, VP8X flags, ANIM loop and ANMF no-blend byte, RIFF size.
- GD 7-bit alpha widening both ways, the missing-library answers of `pg_anim_encode_formats()`, PHP 7.1 syntax.
- Speed on PHP 8.3, 1920 x 1080 dithered: first frame GIF 1.7 s, APNG 1.8 s, WebP 0.3 s; peak memory 32 MB; the kept encoder 2 to 8 MB.

## What is left?
- Only reachable in the milliseconds mode, which no caller uses: a GIF frame over 655 s would wrap its 16-bit delay, and zero frames give a GIF with no image and an APNG with no IDAT (the browser's writers do the same).
- The Imagick frame path (`pg_anim_encode_rgba()`) was read, not run: Imagick is not installed here.
