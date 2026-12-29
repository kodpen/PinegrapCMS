---
name: image-editor-looks
description: The Artifact Canvas's Looks part (ML16): tiles of a palette and a font pair in the Canvas tool's panel, M.lookApply() mapping colours by area and role, the 4.5:1 fallback, fonts, Shuffle
module: image_editor
---

## What does a person see?
- The part "Looks" at the end of the Canvas tool's panel, only on a blank canvas (not on a photo, not on a caller's mini bar). Tiles two a row, each "Aa" in the look's heading font over its five colour dots.
- First the site's colours (`image-editor-site-colors.md`) with the first two font pairs of `image-editor-text-styles.md`, named "Site colours"; then six fixed looks: Sunset, Ocean, Forest, Night, Pastel, Monochrome.
- A press applies the look: one undo step. Then "Shuffle" stands on the part head's right; each press maps the accents one place on (one more undo step).

## What does a look change?
- Nothing is stored: the document's colours and its texts' fonts change, so a saved canvas draws as any other, the server's drawing included.
- A look is `{ id, colors: [ground, text, three accents], head, body }`, a font a Google family and a weight (`M.lookNorm()`: under three hex colours or a missing font, the document stays as it is).

## How are the colours mapped?
- `M.lookColors(doc)` ranks each hex colour once by area and role: a text's colour is text, its background and the colours of its effects (`lookTextColors()`: gradient, outline, echo, splice, highlight, gradient background; since #22783) accents; a filled shape covering half the board or more a ground, a smaller one an accent; an open line or outline counts about its stroke.
- The board's fill (or its gradient's stops) is a ground by the area the ground shapes leave shown. Pictures, stickers and frames keep theirs; a locked layer keeps its colours and font (`image-editor-looks-locked.md`).
- `M.lookMap()`: the largest ground takes the palette's ground, every text colour its text, the other grounds and accents by area in turn over the three accents, started `shuffle` places on.
- `M.lookApply(doc, look)` answers a new document: each text checked against what it stands on (its background, else the top solid or gradient shape under its centre, else the board); under 4.5:1 (`M.lookContrast()`, WCAG) it takes the palette's darkest or lightest, whichever stands out more.
- Then `lookEffects()`: gradient letters and a hollow text's outline are mixed towards that end until they keep 4.5:1 with the ground, a marker, a brush and a gradient background with the letters. The shadow's colour stays.
- The unlocked texts of the largest size take the pair's heading font, the others its body font (`g:<family>` and the weight).
- The canvas's own colour under a see-through ground: `image-editor-looks-canvas-colour.md`.

## How does Shuffle know where to start?
- The editor keeps `lookState` (the look, the document it was applied to, the result). When the document is still the result, Shuffle applies again from that document; after another edit it applies to the document as it is now.

## Where is the code?
- Model section `LOOKS` (`LOOKS_READY`, `lookLum`, `lookContrast`, `lookNorm`, `lookFromSite`, `lookColors`, `lookMap`, `lookLeft`, `lookApply`).
- `assets/js/pg_image_editor_looks.js` (part `looks`, bundled after `resize`): wraps `Editor.panels.artboard`; `applyLook()`, `lookTiles()`, `looksPart()`. The font pairs come from `X.fontPairs()` of `pg_image_editor_textstyles.js`.
- Labels in `pg_image_editor_strings_looks()`; rules under "The Canvas tool's Looks" in `pg_image_editor.src.css`, copied from the font pair tiles.
- Tests: `tests/image_editor_look_test.php`.

## Where did it come from?
- Plan `image-editor-modern-looks.md`, step ML16.

Related: docs/memory/ui/image-editor-text-styles.md, docs/memory/ui/image-editor-site-colors.md, docs/memory/ui/image-editor-panel-turned.md
