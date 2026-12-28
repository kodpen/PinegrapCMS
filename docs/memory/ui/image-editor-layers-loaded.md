---
name: image-editor-layers-loaded
description: Artifact Canvas: a frame drawn outside a save waits for layersLoaded(), else a canvas opened again lacks its photo layers (assistant's picture, eyedropper, transitions, animation preview)
module: image_editor
---

## Why does a frame drawn by renderFrame() lack the photo layers?
- The stage draws a picture layer as an SVG `<image>` by its address. `renderFrame()` paints from `this.pictures`, which only `layersReady()` fills. On a canvas that was only opened nothing had filled it: the photo was white in the frame.
- Seen as (#22738): the assistant told the person that their photo cannot be seen and designed for a white ground.

## What must a new caller of renderFrame() do?
- A save, an export, a presentation: `layersReady()` first. It fails when one picture fails.
- A frame for the person at work: `layersLoaded(doc, late)` (`pg_image_editor_render.js`) first. Each layer of every scene loads on its own, so one that fails leaves the others in; it never fails and waits 3 s at the most (`LAYERS_MOST`). `late` is called once if the rest comes after that, to draw again.
- Who calls it: `assistPictureDraw()`, `eyedropDraw()`, `animPreviewAt()`, and `sceneFx()` once each time its canvas is put up.
- What may have changed during the wait is asked after it: `assistPicTurn`, `this.eyedrop`, `fx.el`.

## Tests?
- `tests/image_editor_layers_loaded_test.php` (under Node, with pictures that load, fail, come late).

Related: docs/memory/ui/image-editor-assistant-picture.md, docs/memory/ui/image-editor-eyedropper.md
