---
name: canvas-3d-drawings-steps-4
description: TH9-TH11 of plans/canvas-3d-drawings.md: a drawing changed by hand, the trial through the live address, the switch Turning object that has a thing drawn from all sides
---

## What does TH9 build?
- Code in files of its own: `ui/image-editor-drawing-3d-hand.md`.
- Under the part "3D drawing" (TH3) of a chosen drawing's panel, from top to bottom, parts of the editor's kit (`ui/image-editor-panel-use.md`):
  - "Thing": a select, when the drawing holds more than one; a press on a thing in the drawing (its `box`) chooses it too.
  - "Colors": a row of dots, the thing's places with their present colour, the largest first, six at most; the chosen one is edited with the colour control (`X.swatches()`).
  - Slider rows "Turn" (z, -180 to 180), "Tilt" (x, -90 to 90), "Lean" (y, -45 to 45).
  - "Room for words", a switch on a thing with `bars` (`blank`): the bars go, and TH4's "Write on it" comes once the answer names the place.
  - The fold "Scene": Ground (see-through or a colour), "Lighting" (five tiles: Daylight, Warm, Cool, Evening, Night), "From above" 0 to 78.
  - The foot bar with Reset: the recipe as it was when the panel opened.
- Each touch is one undo step and a small `change`; the draft is ordered 600 ms after the last touch, a draft of an older touch still waiting is stopped.
- What a control cannot show (a ground of two colours, a light with numbers) reads "Set by the assistant"; the first touch replaces it.
- Screen check: a cut-out and a scene of four things, each control, a refusal; 1440 and 390 px.

## What does TH10 try?
- The whole way as a site has it: Pinegrap AI with TH5a's tools through the live address. The model itself passed before (`-assistant.md`), so no ways are compared.
- `tools/drawing_3d_trial.php`, run on a site whose licence and network reach the address: the twelve requests below, one run each, at most 36 drafts and 12 full sizes; the day's numbers have to hold them.
- Written out: a page with the pictures side by side and a table: drawn, refused and why, model calls, drafts, tokens, seconds. It has passed when ten of twelve are drawn within the eight calls and the others end with a sentence that says why.
- What a tool of the site did wrong is mended in this step; a missing thing or a weak sentence of the guide goes to the architect; the table goes into `-assistant.md`, the pictures to the owner.
- The requests: a returns article's cover, title left; a shop cover with a tag "%50" and a sneaker; a dark cover on website security; a plain ground with a free middle; a square coffee post; a cut-out shopping bag; a plate from above; a tall travel story; accounting; an online meeting; hosting; a toy shop.

## What does TH11 build?
- In the panel of a cut-out drawing the switch "Turning object", off: "Drawn from all sides, so that a page can turn it. Takes about half a minute." Owner: a switch of its own; nothing else asks for it. An assistant sets it (`turning` of `draw_3d`) only when asked for something that turns.
- A `turn` drawing of the chosen thing, 36 views in six columns, `side` as large as the site's own picture limit lets six stand side by side (426 at 2560, never over 512).
- Ordered when the drawing is left, as the full size, and again only after the thing itself changed (its colours or shape, not its turn). Save does not wait; the state line says "Turning object: view 12 of 36".
- Kept in `drawing3d` as `turn` {src, fileId, frames, columns, side}; on Save a file beside the canvas, the WebP as it came (never drawn again as a PNG), its name ending in `-turn36`.
- With the set there, the slider "Turn" shows its views at once; the drawing is made anew when it is let go.
- A row button "Download the 3D file (GLB)"; after a day, when the address has it no more, it says that it is drawn again.

Related: docs/memory/ui/image-editor-panel-use.md, docs/memory/plans/canvas-3d-drawings-layer.md, docs/memory/plans/canvas-3d-drawings-contract.md
