---
name: image-editor-animation
description: The Artifact Canvas's animation as a whole: what binds it (own code, no schema change, editor-only presentation), the AN step ids and their topic files, the timeline keys and the WCAG 2.2.2 note
module: image_editor
---

## What is it?
- Layers move (presets, keyframes, recorded by dragging or following a video's area) on a timeline played, scrubbed and timed on tracks; a canvas may hold scenes with transitions. Saved as GIF, APNG, animated WebP, MP4 or WebM, a PDF of the scenes, or animated SVG; a still save draws every layer at rest.
- The document stays in the file's versions, so a later open edits layers and motion, never frames. Save to Files keeps the Save animation dialog's choices in its `animation.save` (edge, fps, loop, dither, sound), from which a language's copy is made (`core/picture-text-animation-store.md`).

## Which decisions bind it?
- Owner, 2026-11-01 (`workflow/decisions-made-product-16.md`): animation saved as GIF or another format, presentation and video where possible; it widened the SVG-only animation of #4203.
- Own code, no outside engine or library, encoders and muxers included; the server draws the still base, the browser the frames and the encoding. A language's copy: `core/picture-text-overview.md`.
- No schema change: motion and scenes live in the document a version row keeps (at most 1 MB, no `data:` picture).
- Presentation is editor only (#4714, `decisions-made-product-18.md`): Present, PDF, video and GIF; no share link and no widget on the live site. No video widget in the designer: a saved video is a file in Files.
- A move recorded by dragging (owner 2026-11-05, `decisions-made-product-31.md`); Follow (owner 2026-11-16, `decisions-made-product-69.md`).
- Redaction layers never move: one moving away in an export would show what it hides.

## Which step id is in which topic file?
- Other plans and PRs name the steps by id: AN1 motion and the play bar `image-editor-motion.md`, AN2 tracks `image-editor-tracks.md`, AN3 frames and GIF `image-editor-render.md`, AN4 save into Files `image-editor-animation-save.md`, AN5 APNG and WebP `image-editor-encode.md`, AN6 video `image-editor-video-export.md`, AN7a scenes `image-editor-scenes.md`.
- AN7b scenes played `image-editor-scenes-play.md`, AN8 Present and PDF `image-editor-present.md`, AN9 keyframes `image-editor-keyframes.md`, AN10 SVG motion `image-editor-svg-motion.md`, AN12 recording `image-editor-record.md`, FW1-FW3 Follow `image-editor-follow.md`, AN11 this file.
## Which keys does the timeline answer?
- In the Animate tool (`motionKey()`): K plays and pauses; J and L play the preview backward and forward (J or L turns a running preview, #9234); Left and Right step the playhead one frame of 30 fps, Shift one whole second, landing on that grid; Home goes to the start, End to the end; each pauses as a scrub does (`M.timelineKey()`, tested in `tests/image_editor_access_test.php`).
- I and O trim the selected clip's ends, S splits a clip at the playhead (`image-editor-clip-timeline.md`). J, K, L, I, O and S override the Line, Image, Ellipse and Sticker tool letters while Animate is on (`image-editor-access.md`). Up and Down still nudge the selection; a running recording takes none of them.
- A focused scrub slider keeps its own arrows (10 ms steps, `ownsKey()`). The `?` sheet shows a Timeline group when the call has the Animate tool (`M.keyMap()`); Play carries `aria-keyshortcuts="K J L"`.

## Which names does it give?
- Every track row is a group named after its layer, each bar an image named by its kind and times, each diamond a button named by its time; the play bar, the scrub (its time as `aria-valuetext`), the tracks and the scene strip are named regions.

## Why the 5-second note?
- WCAG 2.2.2: moving content over 5 seconds beside other content needs a way to pause it; a GIF, APNG or WebP has none. The panel's whole-animation section shows a note when the play time (all scenes, times the repeat count; forever always) passes 5 s and anything moves (`M.motionLong()`). It warns only.
