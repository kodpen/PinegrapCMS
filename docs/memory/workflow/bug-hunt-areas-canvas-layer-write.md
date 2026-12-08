---
name: bug-hunt-areas-canvas-layer-write
description: Bug hunt of an agent's canvas layer writes (canvas_layer_write.php, canvas_edit.php): five faults fixed, what was read clean, what was left
---

## What was read?
- `includes/workspace/canvas_layer_write.php` and `includes/workspace/canvas_edit.php` (`ws_canvas_edit_apply()` and its helpers), against the editor's model (`pg_image_editor_model.js`: `newId()`, `textFit()`, `lineBox()`, `strokeFor()`; `pg_image_editor_draw.js` `refitLine()`) and the server's text draw (`includes/fn/image_draw.php`).
- Tests: `tests/workspace_agent_canvas_write_test.php`, and every `canvas` test run after the fixes.

## What was fixed?
- A text, icon or shape add with an `x` or `y` that is no number (a word, a list) threw a TypeError in the centring sums: a 500 instead of the 422 `box`. Now refused as `box` first.
- An svg add (the default type) dropped `name` and `lock`, though every add takes them; a later operation naming the layer got `layer`. The one-layer svg add now takes both.
- A `style` with a new `stroke` on a line or arrow kept the old box height, while the editor's `refitLine()` makes the box as thick as the stroke (an arrow as its head). Now `ws_canvas_write_line_refit()` does the same around the same middle.
- An icon or picture add ignored `opacity` (a text or shape took it). Now 0-1, else `style`.
- A `text` operation kept the old box: the server's picture draws a text from its `x`, so a centred or right-aligned text with longer words grew off its place until a browser drew it again. Now refitted as a style change is, the aligned side kept.

## What was read clean or left, and why?
- A name of the editor's id shape (`l3`) given to a layer can later be shadowed by a new layer's id `l3`, an id winning over a name in `ws_canvas_layer_index()`. Left: the fix (new ids skipping names, or refusing such names) changes the editor twin `newId()` too.
- A split svg add (`layers: "split"`) still takes no `name` or `lock`: its layers are several and named from the drawing.
- A `text` operation with blank words is kept (the server draws nothing but a background box, as the editor does); a `box` w or h on a text is redrawn by the editor's fit. Both as built.
- Order, name, lock, the style field checks, fonts, the picture size and the line add read clean.
