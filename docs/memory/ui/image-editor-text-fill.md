---
name: image-editor-text-fill
description: A text's own fill on the Artifact Canvas (ML9): grad, pic and hollow in place of color, M.textFill(), the clip path on the stage, source-in on the canvas, the Text color part's tiles
module: image_editor
---

## What does a text's fill store?
- In place of `color`, a text layer may have `grad` (the Fill part's gradient value, `image-editor-fill.md`), `pic` (`{ fileId, src, name }`: a file from Files cut to the letters, covering the box) or `hollow: true` (the outline alone). `color` stays stored for the Color tile.
- `M.textFill(l)` (model, text section) answers the kind drawn: hollow first, then a gradient `gradNorm()` can draw, then a picture `M.textPic()` keeps (a positive file id and an address, never `data:` or `blob:`), else the colour. An unusable gradient or picture draws the colour.
- A hollow text always has an outline (`M.textEffects()`): its outline's colour, else the text's; an outline width of 0 is drawn as 0.04 em.
- The panel sets one kind and deletes the others' fields (`CLEARED` in `setTextStyle()`), so a document saved before draws as before and a plain text stays one the server can draw.

## How is it drawn?
- The gradient and the picture lie in the text box's frame (`{ w, h }` of the layout), so one gradient or picture runs across every letter, a curved text's turned letters too (ML8, `image-editor-text-curve.md`).
- Stage `textNode()`: the outline letters first, then a rect of the gradient (or an `<image>`, `xMidYMid slice`) under a `clipPath` of the letters. A paint server on each `<text>` would turn with a curved text's letter.
- Canvas `textPaint()` (save, export, frames): the letters filled on a canvas of their own, the gradient or the picture (`M.textPicCover()`) kept there by `source-in`, laid over the outline.
- `ready()` waits for the picture as for the face; a picture that does not load leaves the letters in the text's colour, on the stage too (`pictureLost()`; before #22783 the text was nearly gone there while the save showed it). The typing box shows a gradient's first stop, a hollow text's outline alone.

## Where is it chosen?
- The Text panel's first part, "Text color", is the Fill part (`textFillParts()`) with tiles Color, Gradient, Picture, Hollow. Gradient opens the bar and its rows; Picture opens Import's picker and, once chosen, shows the picture in its tile and a "Choose a picture" row button with the file's name; Color and Hollow show the colour control.
- Picture is offered where Files can be listed (`importApi()`) and never on an opened SVG file, whose save embeds no such picture; a layer that has one keeps the tile.
- Labels `fillPicture`, `fillChoosePicture`, `fillHollow` in `pg_image_editor_strings_fill()`.

## What does not follow it?
- The server's own drawing leaves a text with `grad`, `pic` or `hollow` to a browser (it does not know the fields; `tests/image_editor_text_test.php`).
- A .pptx scene keeps such a text as a picture (`slideBox()` answers null). Text to outlines (`outlineText()`) fills with the colour.
- Added by plan `image-editor-modern-looks.md`, step ML9.

Related: docs/memory/ui/image-editor-text.md, docs/memory/ui/image-editor-fill.md, docs/memory/ui/image-editor-text-curve.md
