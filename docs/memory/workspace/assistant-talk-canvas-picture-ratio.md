---
name: assistant-talk-canvas-picture-ratio
description: A picture of Files added by a talk's design edit with only w or only h keeps its own ratio; both sides are kept as given
---

## How big is a picture added with one side only?
- The other side follows the picture's own ratio, rounded to a whole pixel: a 1600 × 1068 picture with `w` 500 is 500 × 334; with `h` 334 it is 500 × 334 too.
- When the derived side would pass the 100000 limit, it takes the limit and the given side shrinks with it, so the ratio stays: a landscape 1600 × 1068 picture with `h` 100000 is 100000 × 66750, not 100000 × 100000. Same for `w` on a portrait picture.
- Both `w` and `h` given: as given, even if that squeezes the picture. Neither: the default box (40 % of the board, the picture's ratio).
- This holds for Claude's canvas route with action `edit` and Pinegrap AI's `edit_canvas`: both run `ws_canvas_edit_apply()` (`includes/workspace/canvas_edit.php`).

## Where is it done?
- `ws_canvas_box_keep_ratio($layer, $op)` (pure) fills the missing side from the new image layer's default box before `ws_canvas_box_apply()` checks the box. A side that is no number above 0 is left for the box check, which refuses it ("box").
- The open canvas's own picture step (`pg_image_editor_model.js`, `op.natural`) already kept the ratio for `w` alone and rounds the same way.
- The place (`x`, `y`) is not recomputed: without `x`/`y` the layer is centred for the default box, as before.

## What was the symptom?
- Before #16628 (bug #16618), `ws_canvas_box_apply()` copied `w` and `h` one by one, so a picture given `w` 500 kept the default box's height: 500 × 320 on a 1080 board, squeezed.

- Before the follow-up to #16628, the derived side was only clamped to 100000, so `h` 100000 on a landscape picture gave a square box.

Tests: `tests/workspace_canvas_picture_ratio_test.php`.

Related: docs/memory/workspace/assistant-talk-canvas.md, docs/memory/workspace/claude-talk-canvas.md
