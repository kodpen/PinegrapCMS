---
name: canvas-look-fields
description: The modern looks an assistant's change_canvas or an agent's style and background give a canvas (canvas_look_fields.php): fields, ranges, null or "none" to take one away, the kinds, the patch
---

## Which looks, with which ranges?
- `includes/workspace/canvas_look_fields.php`, `ws_canvas_look_value($key, $value, $ground)`: each value checked against the editor's ranges and refused outside them (never cut), so a caller learns its mistake. `ws_canvas_look_text()` is the one line both assistants and the agents' guide read.
- `gradient` {kind linear|radial, angle 0-359, cx, cy 0-1 (on radial alone, the middle without them), stops 2-5 of {at 0-1, color, alpha 0-1 (1 without it)}}; on a ground also {kind blobs, colors 3-5, seed 1+, soft 0-100} (`ui/image-editor-fill.md`, `image-editor-fill-grounds.md`, `image-editor-fill-see-through.md`).
- `glass` {blur 0-40, tint {color, amount 0-60}, edge}; `{}` is the default (blur 12, white 20 %, edge on) (`ui/image-editor-glass.md`).
- `blend` normal|multiply|screen|overlay|soft-light; `texture` {kind grain|paper|dots, amount 1-100, size 1-4, seed 1+} (`ui/image-editor-blend.md`, `image-editor-texture.md`).
- `shadow` {color, alpha 0.05-1 (missing 0.35), blur 0-500, dx, dy -1000 to 1000} in the board's pixels; a text's are divided by its size when written (`ui/image-editor-shadow.md`).
- `soft` 0-100; `inner` {light, shade 0-100 (not both 0), size 1-100, angle 0-359}, `{}` the ready Slight; kept as `innerLight` (`ui/image-editor-soft-edge-inner-light.md`).
- `duotone` [dark, light]; a text's `arc` -360 to 360, `hollow`, `echo` {count 1-5, dx, dy -1 to 1 em, color?}, `splice` {dx, dy, color?}, `marks` [{from, to, kind marker|brush|underline, color?}] at most 200.
- null or "none" takes a look away (also "normal", 0, false, []). null exists because an MCP client may hold an object field to its type.

## Which kinds take which?
- `ws_canvas_look_kind_keys()` (the canvas's `assistLookKeys()` the same): blend and texture on every kind; shadow, soft and inner on all that follow; text gradient, arc, hollow, echo, splice, marks; rect and ellipse gradient, glass; triangle, polygon, star, bubble gradient; line, arrow, pen, path, sticker, glyph, svg nothing more; image and frame duotone.

## How is a look written on the layer?
- `ws_canvas_look_patch()` (an agent's style) and `assistLooks()` in the model's ASSIST section (the assistant's) write it as the panels do: a gradient or glass fill drops the other's value and goes back to solid when taken away; a text's gradient drops a picture or hollow; one of echo, splice, shadow on a text at a time; duotone as `filter` with `duo`.

## Where is it used?
- The assistant's change_canvas: `workspace/assistant-talk-canvas.md`. An agent's `style` and `add` (`ws_canvas_edit_apply()`, refusal code `look`) and `background` (`ws_canvas_board_background()`: gradient and texture, a flat colour drops the gradient): `agent-canvas-layer-writes.md`. The guide's Looks part: `agent-canvas-guide.md`.
- The edit route's item schema does not list the looks: with them `workspace_messages_canvas_edit` was 4,702 bytes, over the 4,096 budget (`api/mcp-tool-budget.md`). The router passes the keys through; the route's `details` and the guide name them.

## Tests?
- `tests/canvas_look_fields_test.php` (values, kinds, patch, change_canvas, an agent's ground, the guide, the canvas under Node).
- Added by plan `ui/image-editor-modern-looks.md`, step ML20.

Related: workspace/assistant-talk-canvas.md, workspace/agent-canvas-guide.md, platform/image-server-draw.md
