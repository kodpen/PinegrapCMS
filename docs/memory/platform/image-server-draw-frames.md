---
name: image-server-draw-frames
description: An animation's frames painted by the server (image_draw.php, #14711): scenes planned, a tile per layer moved as paintMoving() moves it, transitions, limits
module: image_draw
---

## How is a frame painted?
- `pg_image_draw_film($doc, $can, $until)` plans every scene the animation plays (`pg_picture_motion_scene_view()`) with `pg_image_draw_plan()`, each layer's `anim` taken off first (`pg_image_draw_film_still()`); any refusal of a still refuses the whole animation.
- Each visible layer is planned again on a tile of its own (`pg_image_draw_film_layer()`): its box turned by its angle, a text's laid out box grown by its size, a shape's by its stroke, never cut to the artboard, as a layer may move onto it.
- `pg_image_draw_film_frame($film, $t, $w, $h, $tiles)` reads `pg_picture_motion_frame()` (the PHP motion twin, `core/picture-motion-twin.md`), paints each scene at the artboard's size and brings the frame to `$w x $h` (triangle filter).
- A tile is painted once per run (`pg_image_draw_canvas()`, kept in `$tiles`, let go by `pg_image_draw_film_release()`); a typed text gets a tile per count of letters, laid out again as the editor does.

## How does a layer move?
- `pg_image_draw_film_affine()` is the editor's `paintMoving()` transform: shift, then turn and scale around the layer's centre (`x + w / 2` of the document's box), in ImageMagick's affine order. A whole-pixel shift is laid as it is; anything else is one `distortImage()` with a viewport of the pixels it can reach.
- Opacity multiplies the layer's own; a wipe cuts the tile to `pg_image_draw_film_wipe()` (the editor's `wipeRect()` over the layer's bounds) before it moves, to whole pixels.
- A transition lays the scene before at its last moment under the one starting (`pg_image_draw_film_place()`, the editor's `paintScene()`): fade, slide, zoom, a wipe cut after the move.

## How is a video clip drawn?
- Only with a reader of its frames (`pg_image_draw_film()`'s `$clips`): its frame of each moment stretched to its box, its look, then laid by `pg_image_draw_film_clip_maps()` (`core/picture-text-animation-clips.md`, #14719). Without one a clip is error `motion`.

## What does it leave to a browser?
- Error `motion`: a motion the twin does not hold (`pg_picture_motion_held()`) or an in or out kind `draw` (the editor cuts a stroke along its path). Error `board`: no artboard (a photo's base move) or a tile past the artboard's pixel limit.

## Which limits hold?
- `pg_image_draw_limits()`: `frames` 450 (15 s at 30 fps) and `footage` 200,000,000 (frames times the pixels of one); `pg_image_draw_frames_fit()` checks both and the frame's own pixels.

## How close is it?
- Layers are painted at the artboard's size and the frame scaled down, where the editor paints at the frame's size; a wipe's edge is on whole pixels. Fixtures with motion are not in the probe.
