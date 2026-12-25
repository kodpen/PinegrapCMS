---
name: image-editor-clip-mask-motion
description: Artifact Canvas clipping mask in an animation: the mask moves by its own keys and presets, its groups' keys and Attach to, alike on the stage, in the saved video, GIF, frames and the SVG file
module: image_editor
---

## How does a clipping mask move while the animation plays?
- As any layer does: its own keys and presets, then its Attach to target, then its groups' keys; place, size and turn (`M.clipMotionAt()`, over `M.groupMotionAt()`). The clipped layer moves by its own motion, so a picture with keys of its own slides under a mask that stands still, and a mask with keys travels over a picture that stands still.
- Never by its opacity, a wipe, a drawn stroke or a typewriter: a mask cuts with its whole shape at every moment. Before a Pop it cuts small, and past an end of its own (`anim.out.at`) it stays where its exit left it, while the drawn layer would be gone.
- What clips a redaction stays on it at rest in a frame, as the redaction does.
- Symptom (#20225, PR #20231): the saved video, the GIF and the preview while saving cut with the mask at rest, so a clipping group moved by keys slid out from under its star and the frames went empty. The stage carried the mask with the clipped layer: a mask's own keys did nothing there, and a picture's keys took the mask along.

## Where is it drawn?
- A frame (video, GIF, APNG, WebP, a still at a time, a scene's transition, the Save animation preview): `paintLayers()` hands its time to `clipPaint()`, which turns the canvas by `clipMove(mask, time)` before the solid copy is painted. No time: rest.
- A stroke drawn on is prepared without its masks (`drawCut()`), as `clipPaint()` cuts it.
- The stage: the `<clipPath>` lies inside the clipped layer's moving `<g>`, so `clipMoved()` (called by `motionGroup()` and, for a text by word or letter, `motionUnitsGroup()`) gives it a `transform`: the layer's move undone, then the mask's.
- The SVG file: layer and mask moving alike share the one `pgm-n` group; else (`M.clipApart()`) the masks go around the layer's group (`image-editor-svg-motion.md`).
- The server's twin draws no document with a `clipMask` (`pg_image_draw_plan()` refuses it in every scene of a film), so a browser draws it.

## How is it checked?
- `tests/image_editor_clip_mask_motion_test.php`: a canvas of plain pixels under Node: group keys, own keys, Attach to, a group in a group, two masks, scenes, a crop, the whole shape, the stage's transform, the SVG's entries.
- Sandbox (2026-12-24): stage beside frame, WebM, GIF, APNG and the SVG file in Chromium at five times each; a warped and a text mask too.
