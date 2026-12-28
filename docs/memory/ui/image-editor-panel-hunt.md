---
name: image-editor-panel-hunt
description: Bug hunt of the Artifact Canvas's redrawn side panel and its Photos mode (2026-12-28): the focus after a redraw, empty undo steps, typed thousands, what read clean, what was left
module: image_editor
---

## Why does a panel control keep the keyboard focus when the panel is drawn again?
- Most values redraw the whole panel, so the control that was used is replaced. `holdPanelFocus()` in `pg_image_editor.js` wraps the editor's whole `renderPanel` chain and `focusBack()` gives the focus to the control at the same place, with a field's caret. A control that is gone, hidden or disabled gives it to the stage, so keys such as Undo still work.
- Before #22470 a drawn panel alone (Bold, a colour, a hex code with no layer selected) left the focus on the page and the next key did nothing.

## When does a change make an undo step?
- Only when the document differs, or when it continues the step under way (`History.continues()`). A swatch pressed twice, an arrow key at a slider's end and a colour input's closing `change` after its live ones make none, and Redo stays.
- The assistant's job counts the steps it really made, so its Undo never takes back a change of the person's.

## How is a typed number with a point or a comma read?
- `M.numParse(text, separator)`: groups of three behind the other separator are thousands. In a comma panel "1.920" is 1920 and "1.920,5" is 1920.5; in a point panel "1,920" is 1920. "1.5" and "0.125" stay decimals in both.
- Before #22470 "1.920" as a canvas width was read as 1.92 and became the least width, 16.

## What else did the hunt fix?
- Adjust: Reset comes with the first value and leaves with the last (`showReset()`), without drawing the panel under the slider.
- Photos: typed words stay when a photo lands, and Ctrl+S works in the search field; a tile keeps the focus (`image-editor-photos-mode.md`).
- Animate: a long layer name ends in "…"; it pushed the panel sideways.
- Canvas on a photo: Background is one part. `X.swatches()` returns a part already: never wrap it in `X.part()`.

## What read clean?
- Every mode of the item rail and Export at 1,440 px light and 390 px dark, on a photo and on a blank canvas: no sideways scroll.
- Canvas size and Animate's delay and length out of range, with a comma, empty or as letters; undo and redo across panels; several layers with a locked one among them; a hidden layer; a locked picture in Adjust and Crop; a second canvas opened after the first.
- The photo search with no answer, an error and a late answer.

## What is left?
- A locked layer in the panel: #22507 (needs a decision).
- Not looked at: the eyedropper, a path drawn by keyframes, the phone's sheet dragged by a finger.

Related: docs/memory/ui/image-editor-panel-parts.md, docs/memory/ui/image-editor-panel-use.md, docs/memory/ui/image-editor-photos-mode.md, docs/memory/ui/image-editor-keys.md
