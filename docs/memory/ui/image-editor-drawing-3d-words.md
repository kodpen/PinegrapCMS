---
name: image-editor-drawing-3d-words
description: Words and pictures laid on a thing of a 3D drawing: the field on, how a place is turned into the canvas, how a text is fitted into it, what a redraw does with it, its room in a translation
module: drawing_3d_layer
---

## How do words stand on a thing of a 3D drawing?
- A text or picture layer attached to the drawing (`att`) carries `on` { `layer`, `item`, `n`, `fit` }: the drawing's layer, the thing, which of its `write` places, and whether it still stands as it was fitted.
- Two more where needed: `size`, the largest letters asked for; `words`, the text before it was broken into lines (`M.drawing3dWords()`; ignored once the letters differ).
- Code: the blocks "words and pictures laid on a thing" in `pg_image_editor_drawing3d.js`, twins in `drawing_3d_layer.php`; `tests/drawing_3d_words_test.php` runs both on the same cases.

## What does a caller use?
- `M.drawing3dPlace(l, item, n, whole)` / `pg_drawing_3d_place()`: the place as a layer's box (x, y, w, h, rot, ground, ink); null without one or when a crop cut it away.
- `M.drawing3dLay(layer, place, layout, hint)` / `pg_drawing_3d_lay()`: fits a layer that has `on` and `att`: the wrap with the largest letters, in the middle; a picture whole. False when the face cannot be measured.
- `M.drawing3dKeepWords(before, layers, o)` / `pg_drawing_3d_keep_words()`: after a change of one scene's layers. The editor runs it inside `M.attachKeep()`, so every `change()` and an assistant's step on a closed scene have it; `replaceDoc()` and `M.resizeDoc()` too.
- `editor.drawing3dWriteOn(id, item, n)`: "Write on it". `M.drawing3dPlaces(l, lang)`: the places with names.
- The server's own edits of an agent's canvas: `ws_canvas_attach_keep()` runs the twin after each operation (`ws_canvas_drawing_words_keep()`), with this server's letters where it has the face; else the words are carried.

## How is a place read?
- `width` and `height` are taken as percents of the picture's width and height along the place's own turned sides, `angle` in its pixels. `drawing3d.size` (the answer's `width`, `height`) tells a stretched drawing, on which the largest box inside the slanted face is taken.
- A crop leaves the part inside it; the board's edge cuts nothing. `mirror` counts on a picture layer alone: a frame draws its picture unmirrored.

## What happens after a change?
- Same place size: the layer is only moved and turned. Another size, words or face: fitted anew. Moved, turned or sized by hand: `fit` false, from then on carried by the place's move, turn and size.
- Letters in the place's ink take the new ink; hand corrections for a language go along.
- `on` goes, the layer stays: the thing or its place gone, the recipe dropped, the drawing deleted, detached. A copy made with its drawing ties to that copy; a copy alone is carried.
- The full size laid in moves nothing. While 3D is not offered nothing is fitted, words are carried, the field is kept.

## How does typing work?
- The box holds the words as typed (`pre-wrap`), the layer the broken lines; with three lines or more a break may shift when typing ends. A face that loads later fits the text again without an undo step.

## And a translation?
- `M.languageRoom()` / `pg_picture_tr_language_room()` answer the place; under its floor the text is drawn smaller, never past the thing, and marked "Look by hand" (`picture-text-fit-room.md`).

Related: docs/memory/ui/image-editor-drawing-3d.md, docs/memory/ui/image-editor-attach.md, docs/memory/core/picture-text-fit-room.md
