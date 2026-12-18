---
name: image-editor-panel-tools
description: The Artifact Canvas's drawing tool panels (Draw, Sticker, Frame, Redact, Area, Vector, builder, Warp, Puppet) built of the panel's parts: shared helpers, what each control became
module: image_editor
---

## Which panels are built of the parts?
- Draw (and the marking tools of a mini bar), Sticker with Elements, photo frames, Tabler, Icons and Emoji, Frame, Redact, Area (and an erased area's panel), Vector, Scissors, Shape builder, Warp and Puppet: each adds `pgie-parts` to its body (`ui/image-editor-panel-parts.md`). Plan step CP4 of `plans/canvas-panel-redraw.md`.
- Outline's button stands under the Text panel's controls: it is the Text panel's step (drawing line 19), not this one.

## What helpers do these panels share?
- In `pg_image_editor_draw.js`, on `Editor.prototype`: `wordRow(label, choices, value, pick)` (two to four words: an icon row with the words, `.pgie-words`, equal widths; five or more: the editor's select) and `iconTile(icon, label, on, onClick)` (a tile drawing an icon).
- Also there: `slide(label, min, max, value, set, o)` (a slider row: `set(v, true)` while it moves, one undo step a drag, letting go redraws), `asPart(node)` (the colour control in a part until it is one) and `pickedActs(picked)` (Duplicate, Forward, Backward, Delete as an icon row).
- `drawSegment()` and `drawSlider()` stay for the chart's panel (`pg_image_editor_data.js`), not yet turned.

## What did each control become?
- Kinds, warp styles, area shapes, frames and the builder's operations: tiles (the chosen one named in the part head). Builder tiles are actions: no `aria-pressed`.
- Every choice of words (stroke width, fill, line style, arrow heads, eraser size, redact method and area, area mode, subject refine, erase kind, icon set, builder drag): `wordRow()`. Element sets (eight) and emoji categories (eight) are selects.
- Every range: a slider row. A double click sets the tool's default where one exists (sides 6, points 5, inner 48 %, opacity 100 %, smoothing 4, frame width 4, zoom 100 %, tolerance 20, brush 24 px, strength 60).
- Frame's title-row Reset (`Editor.headers.frame`) is gone: Reset is the Frame part head's action while a frame is set.
- A path being drawn has the foot bar: Cancel and Finish path (the Apply button keeps the word Finish path).
- Vector's Smooth, Sharp and Closed: an icon row with their words; Closed is an on-off button.

## How does a part look in a body not built of parts?
- Select's panel shows a drawn layer's, a sticker's or a redaction's own controls with these makers; a part in a padded column (the body, or the layer type's own holder `.pgie-ownpanel`) loses its padding and keeps its hairline (Draw's rules in the stylesheet).

Related: docs/memory/ui/image-editor-panel-parts.md, docs/memory/plans/canvas-panel-redraw.md, docs/memory/ui/image-editor-elements.md, docs/memory/ui/image-editor-frames.md
