---
name: canvas-modern-looks-steps-3
description: Steps ML13-ML17 of plans/canvas-modern-looks.md, layout and speed: layout grids, device frames, copy and paste style with the eyedropper, apply a look, glass
---

## Which steps are there? (claim as `[plan:canvas-modern-looks] ML13 — …`)
ML13 and ML14 close lane 2, after ML12 (ML14 after ML6 too). ML17, ML16 and ML15 close lane 1, in that order, after ML7 (ML15 after ML10 too).

- ML13 (M): layout grids. Elements gains a Layouts chip: twelve grids (six bento, six collage) kept as fractions of a box in a data file beside the shapes file (`ui/image-editor-elements.md`).
  - A press lays a group of photo frames (`ui/image-editor-frames.md`) over the canvas inside a margin. The group keeps `layout`: `id`, `gap`, `radius`, `margin`.
  - Pure `M.layoutCells(box, layout)`. The group's panel has three slider rows that lay the cells again with their pictures kept; resizing the group lays again instead of scaling. Ungroup leaves plain frames.
- ML14 (M): device frames. Photo frames gain a Devices chip: phone, tablet, laptop, desktop screen, browser window. A device is a frame whose `shape` names it: the picture is cut to the screen's rectangle and the body is drawn by own paths from the box (pure `M.devicePath(kind, box)`), `tone` dark, light or a colour. The browser window has an address line with an optional text.
- ML15 (M): copy and paste style; the eyedropper.
  - Ctrl+Alt+C and Ctrl+Alt+V, and two rows in the context menu (`ui/image-editor-keys.md`, `-menu.md`). Pure `M.styleOf(l)` and `M.styleOnto(l, style)`: a drawn layer or element gives colour, stroke, fill, `grad`, dash, radius, shadow, blend, texture and opacity; a text gives font, size, weight, colour or fill, spacing, outline and effects. Never the text, the box or a picture. Between the two families only the shared fields pass.
  - The eyedropper: a button at the end of the core's colour control. The browser's `EyeDropper` where it exists; else the stage is drawn into a canvas at view size (`renderFrame()`), a ring shows the pixels enlarged under the pointer and a press takes the colour. Escape leaves.
- ML16 (M): apply a look. A Looks part in the Canvas tool's panel on a blank canvas: tiles of a palette with a font pair (Site colours with the first pairs of `ui/image-editor-text-styles.md`, then six fixed).
  - Pure `M.lookApply(doc, look)`: the document's colours are ranked by the area they cover and their role (ground, text, accent) and mapped to the palette; a text keeps 4.5:1 against its ground, else the palette's darkest or lightest is taken. The largest text size takes the pair's heading font, the rest its body font.
  - One undo step. Shuffle maps the accents another way.
- ML17 (L): glass. A drawn rect or ellipse with `glass`: `blur` (0-40, thousandths of the canvas's shorter side), `tint` (a colour and 0-60 %), `edge` (a light line inside).
  - Stage: what lies under the layer is shown again inside its shape, blurred (an SVG filter on a `<use>` of the lower layers' group, clipped), then the tint and the edge. Canvas: the canvas so far drawn through `filter: blur()` cut to the shape; where a browser's canvas has no `filter`, pure `M.boxBlur()` three times over the cut pixels.
  - Over a photo it is saved through ML4's premix (the overlay holds the blurred pixels). On an opened SVG it is not offered.
  - The Fill part gains the Glass tile on a rect and an ellipse.

Related: docs/memory/plans/canvas-modern-looks.md, docs/memory/ui/image-editor-frames.md, docs/memory/ui/image-editor-elements.md
