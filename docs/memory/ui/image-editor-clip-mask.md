---
name: image-editor-clip-mask
description: Artifact Canvas clipping mask: a group whose top layer (l.clipMask) clips the others; Make and Release, picking, the layers list mark, stage, PNG/JPEG, SVG <clipPath>, server draw
module: image_editor
---

## Why is there a clipping mask?
- Owner (2026-12-19, agent channel): with a picture and a vector shape selected, the front item clips the one behind it to its shape; the command in the right panel and on the bar over the object. Before it there were only area and eraser masks.

## Where does a clipping mask live?
- On a layer group (`image-editor-groups.md`): its topmost member carries `l.clipMask = <its group id>`. That layer is the mask: it is not drawn, and every other member of the group (inner groups too) shows only inside its shape. No schema; a scene, a copy and undo carry it.
- The mark counts only on a direct member of the group it names (`M.clipIsMask()`). `M.groupTidy()` drops it once the group ends (a delete leaving one layer, Ungroup); `M.groupCopy()` renames it with the copied group, or drops it when the mask is copied alone.
- Code: the CLIPMASK section of `pg_image_editor_model.js`; the editor side in `pg_image_editor_layers.js`; labels `clipMaskMake`, `clipMaskRelease`, `clipMaskMark` in `pg_image_editor_strings_layers()`.

## What do Make and Release do?
- Make clipping mask ("Kırpma maskesi yap", `M.clipMake()`): two items or more, the topmost a closed shape, a closed path or a text (`M.clipMaskable()`), not inside a picked group: `M.groupMake()`, then the mark on the top layer. The new group stays picked. An open path or a line has no area: no mask.
- Release clipping mask ("Kırpma maskesini kaldır", `M.clipOfSelection()`, `M.clipRelease()`): the innermost clipping group holding the selection (the group or one member of it) taken apart; the layers stay in place and the mask is drawn again. Ungroup does the same.
- One undo step each. Offered in Select's panel (Groups row), on the bar over the object and the phone's bar (`M.actionList()`, `s.clipMake`, `s.clipRelease`) and in the context menu (both items, the one that does not apply off).

## How is it picked and moved?
- As a group: a press picks the group, a second click a member (`M.groupDeeper()`), so the picture moves inside the shape; size and turn as a group's.
- `M.hitLayer()` passes over a mask and over a member where the press lies outside a mask's box (`M.clipShows()`); the mask is picked from the layers list.
- The layers list: the clipping group's row has the mask icon instead of the group icon (`row.clip`), the mask's row the mask icon after its name, its words as the title (`row.mask`, `clipMaskMark()`).

## How is it drawn?
- Stage and SVG save: `layerNode()` gives nothing for a mask and wraps a clipped layer in `clipNode()`: a `<clipPath>` of the shapes the mask's own node draws (paths, rects, ellipses, text; transforms carried, defs, the eraser's `<mask>` and pictures left out) beside a group with `clip-path`. An svg layer in the SVG save gets the same wrap (`svgText()`).
- Save's canvas (PNG, JPEG, frames, thumbnails, the overlay): `paintLayers()` skips the mask and paints a clipped layer through `clipPaint()`: on a canvas of its own, then `destination-in` with the mask painted solid (`M.clipSolid()`: opaque black fill, no line, gradient, shadow, eraser or motion; a text keeps its letters and box).
- A hidden mask still clips.

## What does the server draw?
- `pg_image_draw_plan()` refuses (`kind`) a document with any `clipMask`, hidden mask included: a browser draws it.

## What is not done?
- In an animation the clip moves with the clipped layer's own motion. A mask with its own effects (shadow, gradient) clips by its shape only.

## How is it checked?
- `tests/image_editor_clip_mask_test.php`: Make, Release, copy, delete, nesting, the hit, the rows, the bars and the menu, the solid mask, the server's refusal.
- Sandbox, 1440 and 390 (2026-12-19): a picture under a star and under a turned text: stage, PNG and SVG alike; a second click moves the picture inside; Release and undo.
