---
name: image-editor-soft-edge-inner-light
description: Soft edge (l.soft) and Inner light (l.innerLight) of the Artifact Canvas on shapes, texts and pictures: what is stored, how stage and save draw them, the panel parts, an animation's cost
module: image_editor
---

## What do the two looks store?
- `soft` 0 to 100: the layer blurred at its edge; at 100 the blur's standard deviation is 30 % of the layer's shorter side (a text's size). A share of the layer, so a resized one keeps its look.
- `innerLight` `{ light, shade, size, angle }`: `light` and `shade` 0 to 100 are the strength of the white edge toward the light and of the dark one away from it, `size` 1 to 100 how far both reach in, `angle` 0 to 359 the side the light comes from (0 right, 90 below, 225 above left, the default). An assistant or an agent writes it as `inner`; the layer cannot, because a star's `inner` is the depth of its points.
- Without the fields, or with `soft` 0 and both strengths 0, a layer draws exactly as before. A chosen None deletes the field.
