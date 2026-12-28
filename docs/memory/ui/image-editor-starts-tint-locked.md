---
name: image-editor-starts-tint-locked
description: Why a ready design's tint over a whole "Your picture" box opens locked in the Artifact Canvas, so a click picks the box under it; the check that walks every shipped design
module: image_editor
---

## Why does a tint over a "Your picture" box open locked?
- A click picks the topmost visible, unlocked layer (`M.hitLayer()`). In "Duotone quote" a rectangle in multiply lies over the whole box, so a click on the canvas always picked "Box 1" and Select's panel never offered "Choose a picture"; the box was reached only through Layers (#19002).
- A rectangle of a design that covers a whole "Your picture" box lying under it opens with `locked: true` (`coversSlot()` in `startDocument()`, `pg_image_editor_starts.js`). A locked layer lets the press through to what lies under it; what is drawn does not change, so the tint stays over the picture, before and after the box is filled, in the saved image and when the file is opened again.
- The rule is read from the boxes' places, not from a field of the design file: a design added later needs nothing for it.
- To change the tint's colour, a person unlocks it in Layers; a Look leaves it too while it is locked (`image-editor-looks-locked.md`).
- A shape over only a part of the box (the glass card of "Glass card over a photo") stays unlocked: the box is picked beside it.

## What about a canvas saved earlier?
- It stays as it is: only a design being opened is given the lock, never a saved document. There the box is picked in Layers, or the tint is locked by hand.

## How is it tested?
- `tests/image_editor_starts_test.php`: every shipped design is opened on an editor and each unfilled box is asked for by a press in its middle; the failure names the design and what took the press. "Duotone quote" is filled, kept as a canvas save keeps it and opened again: the tint still lies over the picture with its colour, blend and opacity.

Related: docs/memory/ui/image-editor-starts.md, docs/memory/ui/image-editor-starts-designs.md, docs/memory/ui/image-editor-select.md
