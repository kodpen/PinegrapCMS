---
name: image-editor-looks-canvas-colour
description: A Look on an Artifact Canvas whose ground is see-through: the canvas's own colour takes the look's ground colour, lookShine(), a text's contrast on the mixed ground
module: image_editor
---

## What does a Look do to the canvas's own colour under a see-through ground?
- It shows through a gradient ground with a see-through stop, and through ground shapes with an opacity or such a stop that cover the whole board. It then takes the look's ground colour, in the same undo step; before this the old colour stayed and tinted the design.
- `lookShine(doc)` answers how much of it shows (a stop counts by its `alpha`, a shape by its opacity). From a quarter (`LOOK_SHINE`) it counts as the largest ground, so the stops or the shape take accents: else a gradient fading out in one colour would vanish into the canvas. Under a quarter the largest ground stop or shape takes the look's ground too.
- A text's 4.5:1 is checked against the ground as seen, mixed with the canvas's colour (`lookOver()`): a see-through gradient at the text's centre (`lookGradOver()`), or a text at the faded end would take the canvas's own colour. An opaque gradient still counts by its first stop.
- A Transparent canvas stays so; under an opaque gradient the stored colour stays; a photo layer or a photo's canvas changes nothing. A blend mode is not counted as see-through. The other scenes keep their colours, as with every look.

## Tests?
- `tests/image_editor_look_test.php` (`…_canvas_colour_…`).

Related: docs/memory/ui/image-editor-looks.md, docs/memory/ui/image-editor-fill-see-through.md, docs/memory/ui/image-editor-fill-grounds.md
