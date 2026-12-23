---
name: image-editor-soft-edge-inner-light
description: Soft edge (l.soft) and Inner light (l.innerLight) of the Artifact Canvas on shapes, texts and pictures: what is stored, how stage and save draw them, the panel parts, an animation's cost
module: image_editor
---

## What do the two looks store?
- `soft` 0 to 100, the edge blurred; `innerLight` `{ light, shade, size, angle }`: the strength of a white edge toward the light and of a black one away from it (0 to 100), how far both reach in (1 to 100), the side the light comes from (0 right, 90 below, 225 above left, the default).
- An assistant or an agent writes the light as `inner`. The layer cannot: a star's `inner` is the depth of its points, and `builder` and `vector` delete it.
- Both are shares of `M.lightUnit()` (the shorter side, a text's size, at least the line), so a resized layer keeps its look. Numbers in the model's LIGHT section.
- Without the fields a layer draws exactly as before; None or 0 deletes the field.

## Which layers take them?
- `M.LIGHT_KINDS`: drawn layers, paths, texts, pictures, stickers, icons, elements, photo frames. Not a video, a table or a redaction. On an opened SVG file only drawn layers, paths and texts, as Shadow.
- A picture's and a frame's inside stays sharp: only the edge fades, inward. Every other layer is blurred whole.

## Who draws them?
- `pg_image_editor_light.js` wraps each type's `node()` and `paint()`. Stage, PNG, JPEG, WebP, frames and thumbnails so go one way, and a clipping mask or a motion takes the finished look.
- Stage: one SVG filter (`lightFilter()`). Canvas: the same steps (`lightPaint()`) on a canvas of the layer's own size. A drawn layer's or a text's own shadow falls from the finished look.
- A change of one is a change of both. The light is where the layer's blurred shape, moved toward the light, lies past the same shape moved away.
- A blur wider than 8 px is made on a canvas of half, a quarter… the size (`blurred()`): no visible difference, a sixth of the time on a large layer.
- A canvas without `filter` blurs through `M.glassBlurPixels()`: at most 22 of 255 off, at a picture's soft edge.
- Glass keeps `soft` in its cut (what shows through fades too); a clipping mask is its bare shape. "Convert to outlines" keeps the same lengths (`M.lightOnto()`); Copy style carries both.
- The server's own drawing knows neither: such a canvas waits for a browser.
- An exported SVG holds them as filters, which `pg_svg_sanitize()` keeps; imported again they are part of the drawing, not fields.

## Where are they set?
- Two parts after Shadow (after Effects in the Text panel, for selected texts): the row "Soft edge", then "Inner light" with the tiles None, Slight, Strong and a Details fold (Lit edge, Shaded edge, Size, Angle). Another tile keeps the angle.
- The tile is "Slight", not "Light": that key is the light theme's word in the language files.

## What does an animation cost?
- Every frame blurs every layer again. Measured without a graphics card, 1080 x 1080, a frame: 30 layers of 150 px 3 ms plain, 34 soft, 86 lit, 115 with both (a shadow 88); 5 of 1000 px 3 ms plain, 113 soft, 443 with both. Ten seconds at 25 frames: about half a minute more with 30 small layers of both, about two minutes with 5 full-board ones.
- A text entering by letter blurs once a letter.
- A wipe cuts the halo at the layer's box until it ends, on the stage and in the file alike, as it cuts a shadow.

## Tests?
- `tests/image_editor_light_test.php`, `tests/canvas_look_fields_test.php` (`…_soft_edge_…`). Added in PR #18864.

Related: docs/memory/ui/image-editor-shadow.md, docs/memory/ui/image-editor-glass.md, docs/memory/workspace/canvas-look-fields.md
