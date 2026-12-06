---
name: bug-hunt-areas-canvas-video
description: Bug hunt of the Artifact Canvas's video, clips, sound, timeline and export (area 76, 2026-12-04, #13341): the six faults fixed, the issue opened, what read clean, what was not tried
---

## What was read?
- `assets/js/pg_image_editor_clip.js`, `_video.js`, `_sound.js`, `_mix.js`, `_encode.js` (the MP4 and WebM muxers and the encoders), `_render.js` (frames, the job, Save to Files), and the video open, save and upload parts of `includes/fn/image_editor.php`, with their tests. The model's CLIP and SOUND sections were read but not changed (held by #13336).

## What was fixed?
- A clip in a closed scene was silent in play and in a saved video.
- A clip in a closed scene stood still or stayed hidden on the stage while playing.
- A clip running to its scene's end vanished during the scene transition, on the stage and in the export.
- A locked clip was still moved and trimmed by its bar on the tracks and changed from its Clip tab.
- Split the sound or Duplicate at 20 sounds pushed the last sound out of the list.
- A video or sound from this computer was refused in a video project opened as its own canvas.
- Rules and symptoms: `ui/image-editor-video-hunt-fixes.md`.

## What became an issue?
- #13342: Detach sound stays offered on a detached clip and adds the sound again (the fix is in the model's `clipDetachWhy()` and `clipDetachList()`).

## What read clean?
- The export's second decoder per file and its chained requests; every `VideoFrame` closed after painting, also when a decode fails (the clip paints its source in); the source's ticket, wait and flush loop.
- Detach sound and its refusals: one undo step brings the clip's mute back.
- `pg_image_editor_doc_media_fresh()`: only files the opener may pick (no bin, no ERP document, a role-3 user's folders), closed scenes included; others keep their saved address.
- Save beside a video: `get_unique_name()` never over the source; a self-named canvas still checks its folder's edit right and the bin; replace only in the same format.
- The upload's limits against PHP's (`pg_image_editor_upload_limits_of()`), parts counted under the lock, the first part's type, a stale upload removed.
- The mix's gains and placing, the MP4 `stts`/`stsc`/`stco` and the AAC `esds`, the WebM clusters, block times and Opus header.

## What was not tried?
- No browser run: the parts were driven under Node with stubs. Two clips of one file shown at once on the stage (a duplicate as picture in picture) share one source that answers only its newest request; not changed.
