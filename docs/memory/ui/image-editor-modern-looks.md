---
name: image-editor-modern-looks
description: The Artifact Canvas's modern looks as a whole (gradient, blend, texture, shadow, duotone, text effects, layouts, devices, glass, looks): each look's file, the rules every look keeps, what was left out
module: image_editor
---

## Why does the canvas have these looks?
- Owner (2026-12-18): asked what would let the canvas make more modern content and chose all four packages, the surface first (`workflow/decisions-made-product-251.md`). Before them every fill was one flat colour and only text had a shadow.
- Built by the plan canvas-modern-looks (ML1 to ML21), closed in December 2026; the `[NEW]` line: "Added gradients, textures, blend modes, text effects, layout grids, device frames and glass to the Artifact Canvas".

## Which looks are there, and where is each written up?
- Surface: Fill part with Gradient (`image-editor-fill.md`), Blobs grounds (`-fill-grounds.md`, `-scene-ground.md`), Blend mode (`-blend.md`; over a photo `-blend-photo.md`), Texture (`-texture.md`), Shadow on any layer (`-shadow.md`), Soft edge and Inner light (`-soft-edge-inner-light.md`), Duotone (`-duotone.md`).
- Text: Curve (`-text-curve.md`), gradient, picture and hollow fill (`-text-fill.md`), Echo and Splice effects (`-text-echo-splice.md`), Highlight marks (`-text-highlight.md`), By word / By letter entrances (`-text-units.md`).
- Layout and speed: Layouts (`-layouts.md`), Devices (`-devices.md`), Copy style / Paste style (`-style-copy.md`), the eyedropper (`-eyedropper.md`), Looks (`-looks.md`), Glass (`-glass.md`).
- Content: fourteen designs in "Start from a design" showing the looks, forty-four in all (`image-editor-starts-designs-list.md`); the assistant's `change_canvas` and the agents' guide know every field (`image-editor-assistant-looks.md`, `workspace/canvas-look-fields.md`, `workspace/assistant-talk-canvas-looks.md`), with the ready prompt "Make it more modern".

## Which rules does every look keep?
- Own code, no library, no schema: a look is an optional field of the layer or the document; its absence is the old look, and an older document draws as before and is never rewritten.
- One pure function in the model per look, tested under Node, read by the layer's `node()` on the stage and its `paint()` on the save's canvas (`image-editor-parts.md`); frames and video use the same `paint()` through `renderFrame()`.
- The server's own drawing leaves a document with a field or value it does not know to a browser (`platform/image-server-draw.md`); nothing is ported to Imagick.
- A blend, texture or glass over a photo is saved by an overlay the browser premixes against the fetched base; the server's save does not change (`image-editor-blend-photo.md`).
- An opened SVG keeps only what `pg_svg_sanitize()` keeps; a look it cannot keep is not offered there, and its list is not widened without the architect.
- The document's limits stay (1 MB, no inline pixels): a texture or blob ground is made from a seed, never stored.

## What was left out?
- AI picture generation, illustration sets and anything from Canva (`image-editor-content-sources.md`).
- An Imagick port of the looks: a document using one waits for a browser.
- A gradient or texture as a photo's canvas fill (the server paints that fill); asked again if wanted.
- Rich text in one text layer beyond highlight marks (a second font or colour for a word).

## Where is the drawing?
- The Fill part and gradient bar's drawing left the repo at the close-out (`workflow/drawing-leaves-repo.md`): in git at `352d88f7cd`, `docs/memory/ui/image-editor-fill-drawing/` (`image-editor-fill-drawing.md`). The built Fill part is the reference now.

Related: docs/memory/ui/image-editor-overview.md, docs/memory/ui/image-editor-content.md, docs/memory/workflow/decisions-made-product-251.md
