---
name: image-editor-eyedropper
description: Artifact Canvas eyedropper (ML15): the colour control's last button, the browser's EyeDropper, else the stage drawn by renderFrame() with a ring of enlarged pixels; Escape leaves
module: image_editor
---

## Where is it?
- The last button of the core colour control's palette row (`.pgie-dot.pgie-eyedrop`), after the colour input, tooltip "Pick a color from the canvas". Every `X.swatches()` with the colour input has it.
- The core's `swatchTools` (exported as `X.swatchTools`) are makers called with the chosen colour and `pick`; `pg_image_editor_style.js` adds the eyedropper there. `opts.custom: false` leaves both out.
- The palette row's gap is set for eleven dots (`calc((100% - 242px) / 10)`, 308 px on a phone).

## How does it pick?
- Where the browser has `EyeDropper` (Chromium), its own picker: the answer goes to `pick(color, false)`; Escape or a click away takes nothing.
- Else `eyedropOwn()`: the board (`viewRect()`) drawn by `renderFrame()` at its view size (at most 4096 px a side), the open scene's view when there are several. The stage gets `.pgie-dropping` (no cursor) and a ring (`.pgie-dropring`, 11 pixels at 8 times, pixelated, its edge in the colour under the middle).
- While it is on, a redraw of the layers (undo by key, a font that loads) or another moment of the animation draws the picture again (`eyedropFollow()`, `eyedropDraw()`), one drawing at a time; until it is there no colour is taken. Before #17550 it gave the colour from before the change.
- A press on the stage (captured before the tools) takes the colour as `#rrggbb` (`M.styleHex()`) and leaves; a press outside the board or on a clear pixel takes nothing. A picture from another site leaves the canvas unreadable: nothing is taken.
- Escape leaves first of all (`Editor.escapes.unshift`); a second press on the button and another tool leave too. While it is on the status line says "Click a color. Esc to leave." (an `Editor.views` hook, since `render()` sets the tool's hint).

## Where did it come from?
- Plan `image-editor-modern-looks.md`, step ML15, with copy and paste style (`image-editor-style-copy.md`). Labels in `pg_image_editor_strings_style()`.

Related: docs/memory/ui/image-editor-colour-control.md, docs/memory/ui/image-editor-style-copy.md
