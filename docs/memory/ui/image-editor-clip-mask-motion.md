---
name: image-editor-clip-mask-motion
description: Artifact Canvas clipping mask in an animation: the mask moves by its own keys and presets, its groups' keys and Attach to, alike on the stage, in the saved video, GIF, frames and the SVG file
module: image_editor
---

## How does a clipping mask move while the animation plays?
- As any layer does: its own keys and presets, then its Attach to target, then its groups' keys, place, size and turn. The clipped layer moves by its own motion, so a picture with keys of its own slides under a mask that stands still, and a mask with keys travels over a picture that stands still.
- Never by its opacity, a wipe, a drawn stroke or a typewriter: a mask cuts with its whole shape at every moment, before its entrance and after its exit too.
- Symptom (#20225): the saved video, the GIF and the preview while saving cut with the mask at rest, so a clipping group moved by keys slid out from under its star and the frames went empty.
