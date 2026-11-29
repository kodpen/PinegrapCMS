---
name: bug-hunt-areas-artifact-canvas-content
description: The bug hunt of the Artifact Canvas's ready content (AC1 to AC13, night of 2026-11-29): the two faults fixed in Resize to other sizes, what was read clean
---

## Which area was hunted?
- Architect, night of 2026-11-29 (the night's list of ten areas, #12359): `artifact-canvas-content`, the ready content AC1 to AC13 in `includes/fn/image_editor.php`, `assets/js/pg_image_editor_model.js` and `assets/js/pg_image_editor_artboard.js`.
- Left alone: the picture translation files and `image_editor_data.php` (earlier hunts read them), and the files open PRs held that night.

## What did the hunt fix?
- A group's own motion (its `gfx` keys) stayed in the old board's units after "Resize to other sizes", so an animated group moved too far or too little on each made size: `resizeLayer()` scales them as it scales a layer's own keys.
- A text corrected by hand for a language kept its correction box (document units) unchanged in a resized copy, so that language's picture drew the text at the old board's place and size, off a smaller board: the box moves and scales with the text.
- Both: `ui/image-editor-resize.md`; tests in `tests/image_editor_resize_test.php`.

## Which issues did it open?
- None.

## What was read clean?
- Site colours (`pg_image_editor_action_site_colors()`, the list's order, dedupe and #rgb, the JS twin `siteColors()`), text presets and font pairs, element sets and their repaint, Tabler icons (search, markup, repaint).
- Start from a design (index, design and layer checks, text fit and place, the "Your picture" box and its cover); the resize rule (sizes, names, units, axis, stretch and cover).
- Photo frames (shapes, fill, fit, move on a turned frame, zoom), Unsplash and Openverse layers and credits, the content's string and address functions, the New image dialog's create and cancel in the artboard script.

## What was not run?
- No browser: the faults are in pure model functions and are tried by Node tests.

Related: docs/memory/workflow/bug-hunt.md
