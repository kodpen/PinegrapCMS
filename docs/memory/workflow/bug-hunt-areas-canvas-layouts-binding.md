---
name: bug-hunt-areas-canvas-layouts-binding
description: Bug hunt of the canvas's ready layouts and the binding line with Undo (2026-12-08): two fixes (decimals on a layout's chart, Undo only on the newest line), what read clean
---

## Which area was it?
- The ready layouts drawn from the drawing guide (`includes/workspace/canvas_layouts.php`, memory `workspace/agent-canvas-layouts.md`) and the channel line an application's binding of a table to a canvas leaves (`includes/workspace/canvas_binding_lines.php`, memory `workspace/canvas-binding-line.md`). `canvas_guide.php` and `canvas_tables.php` read only.

## What was fixed?
- A layout's chart rounded every axis and value number to a whole one: chart_values such as 0,5 to 1,4 drew the axis 0 · 1 · 1 · 2 · 2 and the value 1; zeros drew 0 · 0 · 1 · 1 · 1. `ws_canvas_layout_number()` now keeps up to three decimals after a comma when the number has them.
- Undo on an older binding line: app binds (line A), a person changes the access, the app sets it back (line B); both lines showed Undo and A's took the table off. Only the newest line of the same canvas and table may undo now (`ws_canvas_binding_line_latest()`).

## What was read and found clean?
- Layouts: the board sizes and scale, the round axis steps, bars ending on one baseline, the chart_values refusals (count, negative, not numbers, a layout with no chart), fill through `ws_canvas_template_fill()`, theme and layout checked by the route before the fill, the list.
- Binding lines: the stored words never name the table, the reader's words name it only when they reach it, the line drawn with `textContent`, who may undo (unbind or bind checks), a deleted canvas (no Undo, a refusal, no error), the undone ref and the redraw.

## What is left?
- Nothing found that needs a decision or a held file.
