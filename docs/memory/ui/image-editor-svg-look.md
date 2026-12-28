---
name: image-editor-svg-look
description: What an imported SVG keeps of its root on the Artifact Canvas (style, opacity, units, preserveAspectRatio), what Break apart passes to each part, and where the panel writes a part's colour
module: image_editor
---

## What does a drawing keep of its root element?
- `M.svgRootLook(attributes, css)` reads the inherited properties (`M.SVG_INHERITED`) and opacity (`M.SVG_WHOLE`) as a browser does: attribute, then the sheet's rule for the root, then the style attribute. Import, Break apart and the agents' split all use it; before #22653 only a few attributes were read, so a root's `style` or class colour turned black.
- An opacity of the root lands once: on the import's inner group, or multiplied into each part's layer opacity.
- A rule through the root's class to its children (`.k path {}`) is not matched after an import: the class is not copied, as its opacity and transform would act twice.

## What happens to percentages and units?
- `resolveUnits()` / `ws_canvas_svg_resolve()` write `%`, `mm`, `cm`, `in`, `pt`, `pc` lengths as plain numbers against the root's view box while the drawing still has it: inside a layer of another size a percentage would be measured anew. A text placed by a percentage can so be a text layer.
- `M.svgRoot()` fits the view box as `preserveAspectRatio` says (`none`, `slice`, the nine alignments).

## What does a part keep of the drawing's layer?
- `drawingState()`: hidden, groups with their look, motion, attachment; for texts taken out too. Opacity is multiplied.
- Shadow, blend, soft edge, inner light, texture and eraser belong to the drawing as a whole and are dropped: on each piece they would fall on the other pieces.
- A `<svg>` inside the drawing is wrapped in a `<g>`, so it stays and can be placed.

## Where does the panel write a part's colour?
- Fill and Stroke: the attribute, and the style too where the part's style or any rule of the document's sheets sets that property (`M.svgStyled()`), as those go over an attribute. A group's children lose their own colour; one a rule may paint gets the colour itself. The swatch shows the colour drawn.

## How does a saved SVG hold a layer's opacity?
- `M.svgFade()` multiplies the layer's opacity with the element's own (attribute, rule or style) and writes it where nothing goes over it.

## How do the browser and the server stay the same?
- `M.svg*` in `pg_image_editor_model.js` and `ws_canvas_svg_*()` in `includes/workspace/canvas_svg.php` are twins: a fix goes into both. Tests: `tests/image_editor_svg_root_test.php`.

Related: docs/memory/ui/image-editor-import.md, docs/memory/ui/image-editor-svg-words.md, docs/memory/workspace/agent-canvas-layers.md
