---
name: image-editor-starts-designs
description: The Artifact Canvas's ready designs for "Start from a design": the index and design files, what a design may hold (looks included), the thirty-seven shipped (AC7, AC8, ML18), their licence and test
module: image_editor
---

## Where are the designs kept?
- `assets/canvas/designs.json`: `{ designs: [{ id, purpose, label }] }`, the tiles' order; each design `assets/canvas/designs/<id>.json`: `{ id, width, height, background, grad?, texture?, layers }`, bottom layer first. Read once a page when the row first opens (config `starts`: `pg_image_editor_starts_urls()` with the index's time).
- `M.startIndex()` keeps an id `[a-z0-9-]` once, a purpose of `M.START_PURPOSES` but all, a label `start…`; 60 at most. `M.startDesign()` refuses a whole design for a wrong id, a size outside 16-8000, more than 40 layers, one bad layer or one look not usable.
- Layers a design may hold: `text` (label key `start…`, font sans, serif or a catalogue `g:` family, x, y, maxW), Draw's shapes `rect`, `ellipse`, `triangle`, `polygon`, `star`, and `slot` (box, radius); fields as `startLayer()` in the model.

## Which looks may a design carry?
- `startLooks()` checks each with the norm the canvas draws it with and keeps it in that form (ML18). Every layer: `blend`, `shadow`. A shape: `texture`, `fill` `gradient` with `grad`, `fill` `glass` (rect, ellipse) with an optional `glass`, `site`. A text: `grad`, `hollow`, `arc`, `echo` or `splice` (not both; not `grad` with `hollow`). A slot: `filter: 'duotone'` with `duo`.
- The board: `grad` (a gradient or colour blobs) and `texture` (not on a transparent board), copied to `doc.artboard` (`startGround()`); the tile draws the gradient through `X.groundSvg()`, no texture (as every thumbnail).
- `site` (1-3) names a Site colour's place on a solid or tinted shape: opened, the shape takes `X.siteColorList()[site - 1]` when the site has it, else keeps its own (`M.startSiteColor()`); the field is dropped. Used only on shapes no text stands on, so no contrast check is needed.
- A slot's `blend`, `shadow`, `filter`, `duo` are drawn on the box (the duotone only once a picture fills it) and kept by the picture filling it (`SLOT_KEEP` in `pg_image_editor_starts.js`).

## Which designs are shipped?
- Thirty from AC7 and AC8 (#11955): every purpose three or more, each in a size that fits it, the five sizes all used. Texts used by several designs share a key (`startQuoteAuthor`, `startShopSale`, `startSignUp`, `startStorySwipe`, `startEventBook`).
- Seven drawn with the modern looks (ML18), words in `pg_image_editor_strings_starts_modern()`:
  - `post-grain-poster` (portrait): a linear gradient ground with grain, an overlay ring and a soft-light circle, big Anton words.
  - `post-bento` (square): two "Your picture" cells and a dark text tile with shadows, a dotted accent tile in Site colour 1.
  - `quote-duotone` (square): a full-board box in a navy-pink duotone under a multiply tint, the quote mark as two bars in Site colour 1.
  - `announce-big-type` (portrait): a grainy dark ground, three huge lines: spliced, gradient-filled, hollow.
  - `sale-curved-badge` (square): a twelve-point star with a shadow, words curved at 120°, a dotted ring.
  - `event-glass` (story): a full-board box under a glass card (blur 24, tint 45 %, edge light) with a shadow.
  - `story-blobs` (story): a colour blobs ground with grain, overlay and soft-light circles, an echoed title, a shadowed line; the soft-light circle in Site colour 2.
- Licence: designs and words are own; faces Google Fonts (SIL OFL); no photo shipped.

## How are they tested?
- `tests/image_editor_starts_test.php`: every shipped design through the check, the labels and the catalogue; opened, kept by `pg_image_editor_canvas_doc_json()` and opened again with its ground and every layer's looks; the looks' checks and refusals; a Site colour; a filled box's duotone; each modern design using the look it is named for.

Related: docs/memory/ui/image-editor-starts.md, docs/memory/ui/image-editor-looks.md
