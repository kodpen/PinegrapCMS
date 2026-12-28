---
name: image-editor-resize
description: The Canvas tool's "Resize to other sizes" (AC9, #11975): the rule placing and scaling layers on another size, the panel, each size saved as a new canvas in Files, the texts under the floor
module: image_editor
---

## What does a person see?
- In the Canvas tool on a canvas (not a photo's canvas), under Canvas size, the button "Resize to other sizes". Opened: every preset as a tick row ("Square · 1080 × 1080"), "Custom size" with width × height (typing a side ticks it), a note, then "Make {n} sizes" (or "Make 1 size").
- Make waits with a sentence when nothing is ticked, and where Files cannot be reached (a channel's or a caller's canvas): "Save this canvas in Files to make other sizes.".
- After Make a line: "{n} sizes made in Files." (or "{done} of {n} sizes were made." when one failed), then "Text smaller than 12 px: ..." naming the texts, Show selecting those of the open scene. Each text is named from its own scene's layers (`resizeTextOf()`): a duplicated scene keeps its layers' ids (2026-11-29 hunt).
- Make writes the open scene's id on each entry (`resizeOnOpen()`), so after a scene switch the line names the right words and Show picks nothing of the new scene (2026-12-08 hunt).

## Where do the sizes go?
- Each size is drawn from a copy (`M.resizeDoc()`) and saved one after the other: a canvas opened from Files as a copy beside its file (mode copy, `copy_name` "<name> <w>x<h>"), a new canvas made in a folder into that folder (mode new, `name`). Export settings never go with them. A failure stops the rest.
- The open canvas is not changed, and nothing opens: the caller's `options.onCreated(files)` hears of them (the File Manager reloads).
- `copy_name` is read only by a canvas copy (`pg_image_editor_save_canvas()`); without it a copy takes the canvas's name as before.

## What is the rule? (model section RESIZE)
- Units: each outermost group is one unit (`resizeUnits()`), every other layer one. k = the scale fitting the old board in the new one (the smaller of the two side ratios).
- A unit scales by k. Its place on each side (`resizeAxis()`): middle in the first third keeps its distance from that edge times k, in the last third from the far edge, between keeps its middle at the same share of the side.
- A unit spanning 90 % of a side (`RESIZE_SPAN`): a rect, ellipse or svg layer, alone and not turned (`RESIZE_STRETCH`), stretches that side with the board (a bar; both sides, a background). Anything else spanning both sides covers the new board by the larger ratio, centred; a picture or text never stretches.
- Text size, stroke, a rect's corners and a shadow's lengths scale by the smaller axis scale (a text's shadow is a share of its letters and follows them; before #22782 the others kept their px, so a story made from a card had a hair-thin shadow); motion keys' x and y by each axis's scale, a layer's own and its groups' (`gfx`). A text's hand corrections per language (`core/picture-text-fit-correct.md`) go where the text goes, width and size scaled as it is (both since the 2026-11-29 hunt; before, a resized copy drew a corrected translation at the old board's place). Every scene's layers are resized; the background stays.
- A text at 12 px or more that falls under 12 px (`RESIZE_FLOOR`) is listed `{ id, scene }` (`''` the open scene). At most every preset and a custom one (`RESIZE_MAX`, 7), a size twice once, custom sides whole numbers of 16-8000 (`resizeSizes()`).

## Why not "As new scenes"?
- The plan's screen offered it, but a canvas's scenes share one board size (`image-editor-scenes.md`); the step asked the architect.

## Where is the code and the test?
- `assets/js/pg_image_editor_resize.js` (part `resize`, bundled after `starts`), wrapping `Editor.panels.artboard` to put its section after Canvas size; labels `pg_image_editor_strings_resize()`; rules under "Resize to other sizes" in `pg_image_editor.src.css`.
- `tests/image_editor_resize_test.php`: sizes, names, the axis rule, a square made a banner (title, corner logo, picture and shape backgrounds, bar, group, small text, scenes), a turned shape, Make on an editor with a stubbed request. The panel was not run in a browser.

Related: docs/memory/ui/image-editor-artboard.md
