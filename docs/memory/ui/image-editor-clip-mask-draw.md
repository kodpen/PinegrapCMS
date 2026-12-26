---
name: image-editor-clip-mask-draw
description: Artifact Canvas clipping mask drawn (stage, SVG, canvas), masks found in the drawn list (closed scene cards, design tiles), copies kept in the group, bracket file names
module: image_editor
---

## How is it drawn?
- Stage and SVG save: `layerNode(l, layers)` gives nothing for a mask and wraps a clipped layer in `clipNode(l, n, layers)`: a `<clipPath>` of the shapes the mask's solid copy (`M.clipSolid()`) draws (paths, rects, ellipses, text; transforms carried, defs, the eraser's `<mask>` and pictures left out) beside a group with `clip-path`. An svg layer in the SVG save gets the same wrap (`svgText()`).
- The masks are searched in `layers`, the list being drawn; left out, the open scene's. A closed scene's card (`sceneThumb()`), a design page's tile (`designThumb()`) and a start design's tile (`startThumb()`) pass their own list, so they cut as the stage does (#16830, #16860). Before, they read the open scene's layers and drew a clipped layer whole.
- Save's canvas (PNG, JPEG, frames, thumbnails, the overlay): `paintLayers()` skips the mask and paints a clipped layer through `clipPaint()`: on a canvas of its own, then `destination-in` with the mask painted solid (`M.clipSolid()`: opaque black fill, no line, gradient, shadow, eraser or motion; a text keeps its letters and box, filled: no picture, hollow, echo or splice). With a time the mask is painted where it stands then: `image-editor-clip-mask-motion.md`.
- Since #17402 the stage draws the mask from the same solid copy. Before, a gradient-filled text mask clipped to its whole box on the stage and in the SVG (the fill's cover rect), a picture-filled one hid everything, and a hollow one cut the PNG to its outline (`tests/image_editor_looks_hunt_test.php`).
- A hidden mask still clips.

## Where does a copy made inside a clipping group go?
- Duplicate (Ctrl+D, the panel, the menu) and copy and paste of layers inside a clipping group keep the copies in that group, just under its mask, with the group's look (`gfx`), so they stay clipped (`M.clipCopyInto()` in `addLayers()`, #16860). Before, the copies went on top outside every group and showed whole.
- A copy of the mask alone, or of the whole clipping group, goes on top outside as before (the mask alone unmarked, the whole group as a new clipping group).

## Do file names with brackets open?
- Yes: `clip-test[1].png`, spaces, `#`, `%` and Turkish letters open from Files' menu, by id and by name, under GD and Imagick (sandbox, 2026-12-19, #16860): the open answer's `url` is `encode_url_path()`d. Files' own item address is not encoded, so a `#` name's thumbnail there breaks (#16862).

## How is it checked?
- `tests/image_editor_clip_mask_test.php`: `test_image_editor_clip_mask_drawn_list` (a closed scene's list), `test_image_editor_clip_mask_copy_stays_in` (duplicate, paste, the mask alone, the whole group).
- Sandbox, 1440 and 390, light and dark (2026-12-19, #16860): a closed scene's card shows the picture cut to the circle (80 of 1200 red cells, as the stage); a duplicated clipped picture stays in the group under the mask.
