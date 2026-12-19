---
name: image-editor-blend
description: Artifact Canvas blend modes on a blank canvas (ML3): l.blend and a group's gfx blend, M.blendTree(), stage mix-blend-mode, canvas globalCompositeOperation, the Blend row, the server
module: image_editor
---

## What does a blend store?
- A layer's `blend`: `multiply`, `screen`, `overlay` or `soft-light`; absent is normal. `M.blendOf()` reads any other value as normal, so an unknown value draws as before.
- A picked group's blend is its own, beside its opacity: `l.gfx[gid].blend` on every member (`M.groupFxSet()`), read by `M.groupFx()`; the members keep theirs.
- It is a plain field: undo, copy and paste, Duplicate and the canvas document carry it with the layer.

## How is it drawn?
- `M.blendTree(layers)` (model, BLEND section): the stack bottom first as `{ layer }` and `{ group, blend, kids }` items; only a group with a blend becomes an item, the others pass through.
- Stage (`renderLayers()`): a layer's own `<g>` gets `style="mix-blend-mode:…"`, a blended group's members sit in one `<g>` with its mode and `isolation:isolate`, so the group blends as one. The frame (`.pgie-frame`) is isolated: layers blend with the board's ground and nothing behind it.
- Canvas (`paintLayers()`, so PNG, JPEG, frames, video and the artboard picture): a blended layer or group is painted on a canvas of its own, then put on with `globalCompositeOperation` set to the mode. A clipped layer goes through `clipPaint()` the same way.
- SVG file and thumbnails get the same markup (`blendNodes()`); `pg_svg_sanitize()` keeps `mix-blend-mode` and `isolation`.

## Where is the Blend row?
- Select's panel, a row under the opacity slider: "Blend mode" and the editor's select with Normal, Multiply, Screen, Overlay blend, Soft light. Several layers chosen: their one value, or a dash when they differ. One undo step a choice.
- Only on a blank canvas (`doc.artboard`): over a photo the server lays the layers on with plain alpha (ML4 premixes). A blend set on a blank canvas stays in the document.
- Over a photo both renderers draw every layer plain (`blendNodes(…, plain)`, `paintLayers()`), so a blended layer pasted there shows on the stage as it saves; its field is kept.

## What does the server draw?
- `pg_image_draw_known()` does not know `blend`, and refuses a `gfx` entry with a blend: such a document is drawn by a browser.

## How is it checked?
- `tests/image_editor_blend_test.php`: `blendOf()`, `blendTree()`, `blendShared()`, a group's blend through `groupFxSet()` and a copy, `setBlend()` and the row's value and dash on a stand-in editor, the server's refusal.
- Sandbox, 1440 and 390, both themes (2026-12-19): a multiply ellipse and a screen group over a gradient ground, and a multiply layer under a clipping mask: stage and saved PNG within 1 level at every sampled point; undo, redo and Duplicate keep it; on a photo no row.

## Where did it come from?
- Plan `plans/canvas-modern-looks.md`, step ML3.

Related: docs/memory/ui/image-editor-fill.md, docs/memory/ui/image-editor-groups-look.md, docs/memory/ui/image-editor-clip-mask.md, docs/memory/plans/canvas-modern-looks-premix.md
