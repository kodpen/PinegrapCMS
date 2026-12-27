---
name: agent-canvas-guide-illustration
description: The drawing guide's part "Illustration" (ws_canvas_guide_illustration_text()): what it says, who is given it, what it costs a request, 120 elements, the room a reply has for an SVG
module: site_banner, designer_ai_photo
---

## What is the part?
- `ws_canvas_guide_illustration_text()` in `includes/workspace/canvas_guide.php`, the last part of `ws_canvas_guide_text()` (#18890): ground, light, volume, shadows, depth, colours, a figure, size, what the server draws alone, words, one look at the picture. In numbers for 1200 x 675, scaled by the shorter side / 675.
- At most 2,500 characters (`tests/workspace_canvas_guide_test.php`): it is sent with every step that may draw.
- Before it the guide spoke of charts, cards and posts and asked for solid colours everywhere, so a scene came out flat. "Solid colours, no transparency" now names charts only.

## Who is given it?
- With the whole guide: `GET /workspace/canvas/guide`, its MCP resource, the assistants' `draw_canvas`, the home page's banner (`designer/site-banner.md`).
- Alone: the Studio Assistant's `draw_illustration`, in its description (`designer/assistant-page-photo.md`).
- The banner and `draw_illustration` are drawn by the server alone, so both also ask for no text, filter, mask or blend mode, and at most 120 elements (60 before: a scene by the part has 60 to 70 without its words).

## What does it cost?
- `draw_canvas` as sent to the model: 8,430 characters before, 11,029 after (about 2,100 and 2,750 tokens at four characters a token). `draw_illustration`: 1,072 and 3,469 (270 and 870).

## Has a reply room for the SVG?
- A scene takes 9 to 15 KB, more than 3,000 tokens: a step that is offered `draw_canvas` or `change_canvas` may answer with 8,000 (`ws_ai_step_room()` in `ai.php`), as a Studio request does; the banner's call too. Other steps keep 3,000. A reply cut at its room is a broken tool call, not a small drawing.

## How was it tried?
- On a sandbox by real requests: an 8.8 KB scene of 65 elements written by the part, `layers: "words"`: 6 of 6 texts became layers, and `pg_image_draw_svg_plain()` takes its art. Then an `add` with gradient, shadow and texture; a browser drew the picture. No model was asked.

Related: docs/memory/workspace/agent-canvas-guide.md, docs/memory/workspace/agent-canvas-words-apart.md, docs/memory/platform/image-server-draw.md
