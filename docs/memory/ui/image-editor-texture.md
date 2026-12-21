---
name: image-editor-texture
description: Artifact Canvas texture (ML5): l.texture, doc.artboard.texture, M.textureTile() from a seed, soft light cut to the layer's shape, the premix, the Texture part
module: image_editor
---

## What does a texture store?
- A layer's `texture` and a blank canvas's ground `doc.artboard.texture`: `{ kind, amount, size, seed }`; `kind` `grain`, `paper` or `dots`, `amount` 1-100 (missing 40), `size` 1-4 (missing 2), `seed` 1 or more (missing 1). `M.textureNorm()` answers null for an unknown kind or an amount of 0: drawn as before.
- Never pixels: the tile is made from the seed. A plain field: undo, copy, Duplicate carry it.
- The ground's texture is the document's, one for every scene (`M.sceneView()` copies the artboard).

## How is the tile made?
- `M.textureTile(kind, size, seed)` (model, TEXTURE section): 256 x 256 grey bytes (`Uint8Array`), around 128, the same bytes for the same kind, size and seed; it repeats without a seam.
- Grain: noise in blocks of 1-8 px. Paper: value noise of two scales with a fine grain. Dots: a dark dot every 8-64 px, the grid shifted by the seed.
- One tile covers `M.textureCell(M.saveBox(doc))`: a quarter of the board's shorter side, at least 16, so the look is the same at any output size. The tile's origin is the board's, not the layer's.

## How is it drawn?
- Soft light at the amount, over what lies under the layer, cut to the layer's own shape. Soft light leaves pure white and pure black as they are: a paper look wants a ground that is not pure white.
- Stage (`renderLayers()`): in the layer's `<g>` after its node, `textureNode()` (`pg_image_editor_texture.js`): a rect over the save box filled with an SVG `pattern` of the tile, `mix-blend-mode: soft-light`, opacity the amount, under an alpha mask (`mask-type: alpha`) of a copy of the node. The ground's lies first in the layers' SVG, uncut.
- Canvas (`paintLayers()`, so saves, frames, video and the artboard picture): `texturedPaint()` paints the layer on a canvas of its own, puts it on, then `paintTexture()` fills the pattern, keeps it where that canvas has pixels (`destination-in`) and lays it in `soft-light` at the amount. The ground's: `paintGroundOn()` wrapped by the texture part. A moving layer's texture follows it (the cut comes from `paintMoving()`).
- Plain (`paintLayers(…, plain)`) leaves it out; a transparent ground gets none.

## Where is it offered?
- `textureHere()`: where `blendHere()` (a blank canvas; a photo whose save premixes), never on an opened SVG file (`svgFileId`). The SVG file and thumbnails draw none.
- Select's panel, after the Opacity and Blend part: the Texture part (`texturePart()`), tiles No texture, Grain, Paper, Dots each showing its tile (`.pgie-fk-tx`), then Strength (1-100 %) and Size (1-4). Several layers: the first one's value, set on all. A drag is one undo step.
- The Canvas tool's panel on a blank canvas: the same part under Background (`groundPart()` wrapped), while the ground is not transparent.

## How is it saved over a photo?
- `M.premixNeeded()` is true for a visible textured layer, so the save fetches the base and premixes (`image-editor-blend-photo.md`); the server is unchanged.

## What does the server do?
- `pg_image_draw_known()` does not know `texture`, so a textured layer is left to a browser; `pg_image_draw_plan()` leaves a board with a `texture` to a browser ('board'). Tests in `tests/image_draw_test.php`.

## How is it checked?
- `tests/image_editor_texture_test.php`: the tile's bytes per seed, kind and size, its mean and seam, `textureNorm()`, `textureCell()`, `premixNeeded()`.
- Sandbox (2026-12-19): a grainy gradient ground, a box with paper, an ellipse with dots: stage and `renderFrame()` within 1 level; a slide-in ellipse keeps its dots in frames; over a photo the premixed overlay laid on the base within 1 level. Panel at 1440 and 390, light and dark.

## Where did it come from?
- Plan `image-editor-modern-looks.md`, ML5.

Related: docs/memory/ui/image-editor-blend-photo.md, docs/memory/ui/image-editor-fill-grounds.md, docs/memory/platform/image-server-draw.md
