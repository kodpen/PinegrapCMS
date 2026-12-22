---
name: assistant-talk-canvas-checks
description: What change_canvas and canvas-steps refuse: a step's fields and values, a layer by id or name, a step that changes nothing, a font, an alignment or a fill the canvas passes over
---

## What does the check read?
- `ws_talk_canvas_ops_check($value, $asked, $file)` (`includes/workspace/assistant_talk_canvas.php`): known ops (`ws_talk_canvas_op_fields()`) with their own fields only, numbers within 100000, `color` `#rgb`/`#rrggbb`, `fill` that or `none`, a layer on every layer op.
- A fault refuses the whole call ("Operation n: … Nothing was changed."), so the assistant learns it in the same run and does not claim it. The canvas shows a step it passes over as done, so what it would pass over is refused here.

## How is a layer named?
- By its id, else its name; the kept step carries the id. A name two layers of the outline carry is refused with their ids, and so is a name an add of the same call gives when a layer already has it.
- With Selection a layer of the outline not chosen is refused. A layer the outline does not name, or a work file without `kinds`, is left to the canvas.
- A step on a locked layer is refused unless one before it unlocked the layer: `assistant-talk-canvas-locked.md`.

## Which steps change nothing and are refused?
- `ws_talk_canvas_empty_fault()`: lock without `locked` (the canvas would unlock), text or name without words, style without a field, box without x, y, w, h or rot, a width or height of 0 or less.
- box with w or h on a text: its box follows its letters; x, y, rot and the size of style.
- `font` outside `ws_canvas_write_stacks()` (sans, serif, hand, display, mono, the model's TEXT_FONTS) and `align` other than left, center, right.

## What does style take on each kind?
- `ws_talk_canvas_style_fields()`: text font, size, weight, italic, align, color, fill, opacity; a drawn shape color, fill, stroke, opacity, radius on rect and bubble; a line, an arrow and a pen stroke no fill (a path may be closed and keeps it); glyph color, opacity; svg, image and the rest opacity. Looks: `assistant-talk-canvas-looks.md`. text only on a text layer (#16473).

## Tests?
- `tests/assistant_canvas_hunt_test.php`, `tests/assistant_canvas_test.php`, `tests/assistant_canvas_steps_test.php`.

Related: assistant-talk-canvas.md, assistant-talk-canvas-hunt.md, ui/image-editor-assistant-steps.md
