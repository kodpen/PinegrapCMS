---
name: assistant-talk-canvas-looks
description: change_canvas's modern looks: the looks on add and style, the ground's gradient and texture, add device and layout, the look op, and what the assistants are told of when each serves
---

## Which looks does change_canvas take?
- add and style take the looks of the layer's kind (`ws_canvas_look_fields()`; "none" written as null), the same check as an agent's style (`canvas-look-fields.md`). On style a layer whose kind the outline names is held to `ws_talk_canvas_style_fields()`, which adds its kind's looks; an unknown kind is checked for the values only.
- background takes color, gradient (linear, radial or blobs) and texture, at least one (`ws_talk_canvas_ground_check()`).
- look takes look sunset, ocean, forest, night, pastel or mono (`ws_talk_canvas_looks()`, the Canvas tool's ready looks, `ui/image-editor-looks.md`); the tool's text says a [locked] layer keeps its own colours and fonts.

## How are devices and layouts added?
- add type device: device phone, tablet, laptop, desktop or browser; tone dark, light or #rrggbb; address (120 letters) a browser's only; x, y, w, name.
- add type layout: grid an id of `assets/canvas/layouts.json` (`ws_canvas_look_layout()`), gap 0-100, corners 0-200, margin 0-200 (thousandths of the shorter side), x, y, w, h. The server writes the grid's `cells` into the op, so the canvas needs no layouts file.
- A field of the other type (grid on a shape, tone on a text) is refused with "use type …".

## What are the assistants told?
- `ws_talk_canvas_ops_text()` names both types and look, then `ws_canvas_look_text()` and: "A modern piece: one grainy gradient or blob ground, one accent colour, big type; glass only over a busy ground."
- How the canvas runs them: `ui/image-editor-assistant-looks.md`.

## What is left?
- The Assistant tab's ready prompt "Make it more modern" (ML20): the tab has no ready prompts yet, so the row is a screen change of its own.

## Tests?
- `tests/canvas_look_fields_test.php`. Added by plan `ui/image-editor-modern-looks.md`, step ML20.

Related: workspace/assistant-talk-canvas.md, workspace/canvas-look-fields.md, ui/image-editor-assistant-looks.md
