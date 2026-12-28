---
name: canvas-drawing-quality-overview
description: Drawings of a Claude artifact's quality on the Artifact Canvas, their words text layers a translation reaches, start here: why, the rules, which file holds what, the measure, what is open
---

## What was asked, and why?
- Owner (2026-12-23): a site's drawings, or at least the words in them, should come from the Artifact Canvas, so that a page in another language shows them translated; and whether the canvas draws at a Claude artifact's level.
- One scene tried that day: kept as one layer it was drawn as the browser draws it (0.08 % off), so the engine was not the gap. The gaps: a drawing taken apart was saved cut (7.8 % off), words in the art were no text layers, an agent's save into Files dropped the layers, the guide had no word on illustrations, the canvas's own shapes had no soft edge or inner light.

## What does every part keep?
- No schema change, no library; the SVG sanitizer's list is not widened; a document's limits stay (1 MB, no inline pixels).
- A save keeps what the stage shows, by the editor or the server. What the server cannot draw whole waits for a browser.
- Nothing is lost in silence: a word, a picture or a look that cannot be a layer is named, in an agent's answer, on a person's panel.
- Words become the text layers there are: no second store, no second way to draw a language's picture.

## Which file holds what?
- A saved picture is whole (#18793): `ui/image-editor-svg-picture-frame.md`. A save that cannot keep its layers says so (#18794): `ui/image-editor-canvas-save-kept.md`.
- Words apart, `layers: "words"` (#18799): `agent-canvas-words-apart.md`. "Take the words out" (#18881): `ui/image-editor-svg-words.md`. Pictures inside an imported SVG (#18971): `ui/image-editor-svg-pictures.md`.
- An agent's save into Files keeps its layers (#18795): `agent-canvas-save-layers.md`. A picture with words into Files (#18882, #18986): `api/api-file-drawings.md`, `core/picture-drawing-waiting.md`.
- A record's pictures wait for their translation (#18797): `core/picture-text-record-rows.md`.
- The guide's Illustration part, `add` takes the looks (#18890): `agent-canvas-guide-illustration.md`, `agent-canvas-layer-writes.md`; its numbers: `canvas-drawing-recipe.md`.
- Kerning, weights 500 and 800 (#18800): `ui/image-editor-text-kerning-weights.md`. Words left in a drawing (#18879): `ui/image-editor-svg-fonts.md`.
- See-through stops, a radial centre (#18796): `ui/image-editor-fill-see-through.md`. Soft edge, Inner light (#18864): `ui/image-editor-soft-edge-inner-light.md`.
- The server draws words alone (#18798, #18902): `platform/image-server-draw-fidelity.md`, `platform/image-server-draw-font-fetch.md`, `platform/image-server-pair-kerning.md`.

## How is it measured?
- Two scenes of 1200 x 675 in `tests/fixtures/canvas_words/`: `scene.svg` as a model writes one (groups, a class rule, blurs, 13 texts), `scene-plain.svg` the same by the recipe, no filter, 14 words.
- "Off" is the share of pixels more than 8 of 255 away from the browser's own drawing of the file. A change to what is drawn gives both scenes' figures before and after.
- On a sandbox (`tools/setup_sandbox.sh`): the document from `ws_canvas_from_svg()`, drawn as `workspace_canvas_picture.js` draws it (`canvasOpenDoc()`, `layersReady()`, `drawArtboard()`), against a screenshot of the SVG at scale 1.

## What is open?
- Both scenes drawn again by every route, all parts in: not done at the close (2026-12-28). Each part's file holds its own figures.
- For the owner, not asked: whether Pinegrap AI looks at its own drawing and corrects it once, one more model call a drawing.

## What is not in it?
- A 3D scene or an HTML artifact as a layer: a 3D render comes in as a picture, its words laid over it.
- Slanted words, words on a path, right-to-left words: they stay in the drawing, named.
- A model that makes pictures, illustration sets, an Imagick port of the looks (`workflow/decisions-made-product-251.md`).

Related: docs/memory/workspace/agent-canvas-overview.md, docs/memory/ui/image-editor-overview.md
