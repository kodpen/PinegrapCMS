---
name: image-editor-video-decode
description: How the Artifact Canvas reads a video: own MP4 and WebM demuxers in the model, WebCodecs decoding, the frame cache, seeking, the messages when a browser cannot decode
module: image_editor
---

## Where is it?
- The VIDEO section of `assets/js/pg_image_editor_model.js` (pure, Node-tested in `tests/image_editor_video_decode_test.php` over `tests/fixtures/video/`) and the part `assets/js/pg_image_editor_video.js` (labels `pg_image_editor_strings_video()`).

## What does the model give?
- `videoDemux(bytes)` → `{ kind: 'mp4'|'webm', duration (ms), tracks }`; a track has `kind`, `codec` (the WebCodecs string), `description`, `width`/`height` or `rate`/`channels`, `samples` in decode order as `{ at, size, ts, dur, key }` (times in microseconds, presentation time). The type is told by the bytes (`videoKind()`), never by the name.
- MP4: stsd (avcC, hvcC, vpcC, av1C, esds, dOps), stts, ctts (v1 signed), stss (absent: all key), stsz, stsc, stco/co64, the edit list's first real edit shifts times (so B-frame files start at 0). Fragmented MP4 (mvex + moof) is refused.
- WebM: Info (TimecodeScale, Duration), Tracks, Clusters with SimpleBlock and BlockGroup (key = no ReferenceBlock), Xiph, fixed and EBML lacing; a Segment or Cluster of unknown size (a recorder's) ends at the next id a Cluster cannot hold; no Duration → the last sample's end.
- Errors are `Error(code)`: `video-format`, `video-broken` (also samples past the file's end), `video-fragmented`; the part adds `video-webcodecs`, `video-notrack`, `video-codec`.
- `videoSeek(track, us)` → `{ frame, from }`: the sample with the latest presentation time not after `us` (the first before the start) and the key frame before it in decode order. `videoCache(max)` keeps decoded frames by sample index and closes the least recently used; `videoCacheSize(w, h)` is about 192 MB of RGBA, 8 to 90 frames.

## How does a source decode?
- `X.video.open(data)` (Blob, bytes; an animated picture gets a `PictureSource`, `image-editor-animated-picture.md`) → a source after `VideoDecoder.isConfigSupported()`; `frameAt(ms)` gives a copy of the frame (the caller closes it). What to feed, wait for or flush is the model's pure `videoFeedPlan()` and `videoOnWait()`; the source holds the decoder's place: `next` (the sample fed next) and `pending` (fed, not out yet).
- Every request keeps the decoder fed `videoFeedAhead()` samples past the asked one (12, at most the cache less 2), a cached frame's too while the decoder stands past it. A frame in `pending` is waited for, never reset; one ahead within 30 samples of its key frame is decoded on; else reset and decode from the key frame.
- A wait of 250 ms that runs out waits again while the decoder has samples queued, feeds on while there are more, and flushes only at the end of the stream (at once, no wait) or after 2 s with nothing out (`VIDEO_STALL_MS`). After a flush the decoder needs a key frame again.
- Until #9952 a lookahead of 4 was fed once, never topped up: each window's last frames waited 250 ms, a flush, then a decode again from the key frame; a 7 s 720p H.264 file with B-frames showed 19 of 210 frames in Animate. After (headless Chromium): 210 of 210, each sample decoded once.
- Scrubbing back and J (reverse play): a frame no longer cached is decoded again from its key frame.
- The cache keeps a copy of each decoded frame (drawn on an OffscreenCanvas, `own()`) and closes the decoder's at once: Chrome's hardware H.264 decoder stops after nine held output frames, so a 720p MP4 hung at its tenth frame until #8483. The copy costs about 5 ms a 720p frame.
- Requests run one at a time; one overtaken by a newer one answers from the cache only.
- `X.video.message(e)` gives the label; `editor.videoOpen(data)` shows it as an error toast. A codec the browser cannot decode (H.265 in Firefox, in Chrome without hardware support) is named.

## What is left to later steps?
- Sound decoding (V4, V7); the source still reads the whole file into memory (V8 only uploads in parts). The layer asking for frames: `image-editor-clip.md`.
