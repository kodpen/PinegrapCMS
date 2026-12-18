---
name: canvas-modern-looks-premix
description: Plan canvas-modern-looks, ML4: how a blend mode, a texture or glass over a photo is saved without changing the server, by an overlay the browser premixes against the base picture
---

## Why is a premix needed?
- A photo is saved by the server on the original's pixels: the browser sends the recipe and an overlay PNG of the layers at output size, and both engines lay it on with plain alpha (`platform/image-editor-save.md`). A layer that multiplies or blurs what lies under it cannot be said in a plain overlay drawn alone.
- A blank canvas has no such limit: the browser paints the whole picture.
- Porting blend modes to GD and Imagick was not chosen: GD has no such modes before PHP 7.2 and only two after, and the two engines would have to match the browser's rounding.

## How does it work?
- Only when a visible layer has a look that reads its backdrop (`blend`, a texture, glass) and the document has a photo; else the save is today's.
- The save fetches the base at output size (action `base`, the picture as the server draws it without layers; animation already uses it).
- Two canvases: `F`, the base with every layer painted over it as the stage shows it; `N`, the layers alone on a clear canvas with every blend taken as normal.
- For each pixel the overlay is alpha `a` from `N` and the colour `(F - (1 - a) x B) / a`, cut to 0-255; `a` of 0 stays clear. Laid on the base with plain alpha it gives `F` again: the standard formula of a blend over an opaque backdrop.
- Where the base itself is see-through the pixel is taken from `N` (a blend over nothing is plain, as browsers do).
- Rows are worked in strips (`M.premixRows()`), so a 48 MP photo never holds three whole pictures as pixel arrays.

## What must hold?
- The recipe, `pg_image_edit_apply()` and both engines do not change. The crop shape still cuts last on the server.
- The base fetched is the same recipe the save sends (turns, straighten, crop, size, colour, sharpen, vignette). A document whose geometry changed since the base was fetched fetches it again.
- A JPEG base rounds: the step measures the saved file against the stage and names the largest difference it found (expected within 2 levels of 255).
- A photo too large for the browser's canvas already cannot draw its overlay; nothing new is refused.
- The base's fetch is one more request on such a save: the Save button's working state covers it, and a failed fetch stops the save with the editor's usual notice, never a save without the look.

## What is tested?
- Pure `M.premixPixel(base, plain, full)` for each mode with known pixels, half alpha, a clear base and a clear overlay; `M.premixRows()` over a strip boundary.
- On a sandbox: a multiply colour box and a soft-light grain over a photo, saved as JPEG and PNG, laid beside the stage at 100 %; the same on a turned and cropped photo.

Related: docs/memory/plans/canvas-modern-looks-steps.md, docs/memory/platform/image-editor-save.md, docs/memory/ui/image-editor-render.md
