---
name: image-editor-style-copy
description: Artifact Canvas copy and paste style (ML15): Ctrl+Alt+C/V and the menu's Copy style and Paste style, M.styleOf()/M.styleOnto(), the two families and the shared fields
module: image_editor
---

## How is a style copied and pasted?
- Ctrl+Alt+C takes the look of the first selected layer that has one (`styleSource()`), toast "Style copied"; Ctrl+Alt+V lays it on the selected unlocked layers, one undo step. Cmd+Alt works too; a Mac's menu shows ⌃⌥ (Cmd+Option+C is the browser's inspector).
- The keys are read by `e.code` (KeyC, KeyV), since Alt changes a Mac's `e.key`; the handler sits first in `Editor.keys`, ahead of the layers' Ctrl+C.
- Context menu: "Copy style" and "Paste style" after Paste, each with its shortcut at the row's end (`kbd.pgie-ctxkey`, the 4th entry of a menu command); shown only when a selected layer has a look or a copied one may go on (`s.styleCopy`, `s.stylePaste` of `M.menuList()`).
- The copied style lives in `this.styleClip` for the open editor only; it is not the layers' clipboard.

## What does a style hold?
- `M.styleOf(l)` (model, STYLE section): `{ family, ... }`, null for a picture, a sticker, an icon, a frame or a video.
- Family `shape` (drawn kinds, paths, Elements' elements): colour, stroke, fill, `grad`, `glass`, dash, radius, a path's `ink`, shadow, `soft`, `innerLight`, blend, texture, opacity. An element gives only its paint's colour and the shared fields.
- Family `text`: font, size, weight, italic, spacing, line height, colour, `grad` or `hollow`, outline, `echo`, `splice`, shadow, `soft`, `innerLight`, blend, texture, opacity.
- Never the text, the box (x, y, w, h, rot) or a picture: a text's `pic` fill is not copied and gives way on the target.
- The shadow is kept in px (a text's em times its size), so it passes between families.

## What passes between the families?
- `M.styleOnto(l, style)` answers a copy. Same family: every field of it. Across: only `STYLE_SHARED` (colour, gradient, shadow, soft edge, inner light, blend, texture, opacity).
- A gradient fills a closed shape from a text; a plain colour takes a shape's gradient fill's place. A shadow passed onto a text drops its echo or splice (one effect at a time).
- A field the target's kind cannot take stays: no fill on a line, a radius only on a rect or bubble (held to `maxRadius()`), glass only on a rect or ellipse. A line's box is refitted to a new stroke; a line, an arrow and an open path keep their own stroke when the style's is 0 (a filled box's), or nothing of them would be seen (#17550).
- Where the canvas draws no blend or texture (`blendHere()`, `textureHere()`), or glass on an opened SVG file, `pasteStyle()` leaves those fields as they are.

## How is it checked?
- `tests/image_editor_style_test.php`: each family's fields, an element, a picture, the cross pass, the radius and line refit, the menu rows, the labels.

## Where did it come from?
- Plan `image-editor-modern-looks.md`, step ML15; the eyedropper beside it: `image-editor-eyedropper.md`.

Related: docs/memory/ui/image-editor-eyedropper.md, docs/memory/ui/image-editor-menu.md, docs/memory/ui/image-editor-keys.md
