---
name: image-editor-svg-fonts
description: Words left in a drawing (an svg layer of the Artifact Canvas) are painted in the site's font (#18879): the face a word names, its file in the picture and on the stage
module: image_editor
---

## In which font are the words of an svg layer painted?
- In the face they name, on the stage and in every picture the browser draws of the canvas (save, export, thumbnail, frames). An SVG painted as a picture loads no web font of the page: before #18879 its words fell back to a font of the computer, beside a text layer in the right one; the stage was right only when something else on the page had loaded the family.
- `M.svgWordFace()` reads the computed font list as a browser does: the first family of the Google catalogue or of the site's styles (action `text_fonts`, asked only for a family the catalogue lacks) counts. A system font before it ends the search; a family nobody knows is passed. No such family: painted as written.
- The face is the computed one of each text and tspan, class rules and inheritance included, read in a shadow tree the panel's rules do not reach. A text of the definitions that a `use` draws counts as styled where it is defined.

## How does the font get there?
- The last block of `pg_image_editor_svg.js` wraps the svg type's `node`, `ready` and `paint`. The file is the one the outlines use (action `font`), through `X.fontFile()`: one fetch a face and page, shared with Convert to outlines.
- Each face has a name of its own, `pgie-w-<family>-<weight>[i]`, set on copies of the words right before the family it stands for. Under the real name one weight added to the page would change the panel's own Inter and the text layers.
- The layer's picture gets an `@font-face` rule per face, the file as base64; the stage gets the same bytes as a `FontFace`. The descriptors are what the file says it is (`M.svgFontFacts()`, its OS/2 table): a family without the italic is slanted by the browser, as on a page. A family without a bold is named as the weight asked, so its words are not thickened (`image-editor-text-one-weight.md`).
- A stroke drawn on (`drawCut()`) paints a picture of the stage's node: `svgWordStyle()` puts the rules into it.

## What if a face does not come?
- `ready` keeps the plain picture too. A save waits for the faces at most 8 seconds, then paints with those that came; the rest falls back as before. A later one joins at the next `ready`; the stage changes by itself when it comes. A refused face is asked again after a minute.

## What never holds a font or a face's name?
- The document, a saved or exported SVG (`svgText()` reads the markup) and what an agent gets.

## What is not covered?
- The server's own drawing: `platform/image-server-draw-fidelity.md`.
- A layer's box is measured in the font the page has at that moment (`svgLayers()`, `svgRemeasure()`), not under the face's name; the picture's frame leaves room for wider letters (`image-editor-svg-picture-frame.md`).

## How near is it?
- One layer against the browser's drawing with the fonts loaded, pixels more than 8 of 255 off: `scene.svg` 0.50 % before, 0.12 % after; `scene-plain.svg` 0.43 % before, 0.13 % after. Broken apart into 47 and 61 layers, painting takes as long as before.

## Tests?
- `tests/image_editor_svg_fonts_test.php`, over a stand-in of the page.

Related: docs/memory/ui/image-editor-svg-picture-frame.md, docs/memory/ui/image-editor-outline.md, docs/memory/ui/image-editor-svg.md
