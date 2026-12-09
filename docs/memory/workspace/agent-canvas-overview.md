---
name: agent-canvas-overview
description: Start file of the agent-canvas-* cluster: an agent designs on a Workspace canvas through the API, MCP and the assistants' tools; the binding decisions, the parts and which file holds each
---

## What is it?
- An agent (a channel's application, Claude, Pinegrap AI or a model assistant) makes a design as a canvas: a message whose picture opens in the Artifact Canvas with its layers, as a person's would. A chart, a banner, a post picture or a slide is a canvas.
- Owner (2026-11-11, #8762): no second tool beside the canvas; it is strengthened until a design comes out through the API, in every channel the agent is added to (`workflow/decisions-made-workspace-16.md`).

## What binds every part?
- One set of operations for the API route, its MCP tool and the assistants' `edit_canvas`; a new one goes into all three and the `of` list (keys: a route of their own).
- A layer the server writes is one the editor's model (`assets/js/pg_image_editor_model.js`) accepts: each kind has a test that runs the same step through the model in Node.
- The limits: artboard 16 to 8000 pixels, a document of 1 MB, 20 operations a call, 30 scenes for an agent.
- Each write is a new version made by the agent (kept with the original and the last ten), its picture pending until the server or a member's browser draws it.
- Owner (2026-11-11, #8762): the server's drawing is optional, never required; a host without a usable Imagick loses nothing, a member's browser draws there (`agent-canvas-picture.md`).
- A new limit or a schema change is named in its own PR with its reason; a column is asked first.

## Which file holds what?
- Drawing a canvas from SVG and reading one, who may: `agent-canvas-svg.md`.
- The SVG taken apart into a layer per element: `agent-canvas-layers.md`; texts and pictures as their own layers: `agent-canvas-split-parts.md`.
- Edits in place (the operations, 409 when stale, the agent's version, Undo): `agent-canvas-edit.md`.
- Layers written one by one (text, picture, shape, icon, style, order, name, lock, the fonts route): `agent-canvas-layer-writes.md`; group and ungroup: `agent-canvas-groups.md`; animation keys: `agent-canvas-keys.md`.
- The board's size, background and scenes: `agent-canvas-scenes.md`.
- Templates a person marks and an agent fills: `agent-canvas-templates.md`; a .pptx, Tabler, styles: `agent-canvas-ready-content.md`; stock photos: `agent-canvas-stock-photos.md`.
- Ready layouts drawn from the guide, filled the same way: `agent-canvas-layouts.md`.
- The drawing guide read before drawing (boards, grid, type, palettes, charts): `agent-canvas-guide.md`.
- A chart drawn by the server from data (the chart operation, the channel's colour): `agent-canvas-chart.md`.
- The picture, drawn by the server where it can, else by a browser: `agent-canvas-picture.md` (the server's drawing: `platform/image-server-draw.md`).
- Saving into Files (a picture or a .pptx) under the risk tiers: `agent-canvas-save.md`.
- The assistants' tools (`draw_canvas`, `read_canvas`, `edit_canvas`): `agent-canvas-assistants.md`.

## What is not part of it?
- Live pages an agent writes in HTML: `agent-page.md`; their Chart.js charts take the guide's look by the `chart_guide` preset (`agent-page-libraries.md`).
- Translating the words in pictures in the background on the server's drawing (owner 2026-11-11, #8762): wanted, not planned yet (a plan of its own).

## How is a new part added?
- The pure step goes into its own file under `includes/workspace/canvas_*.php`, called from `ws_canvas_edit_apply()` (`canvas_edit.php`) with its refusal code and sentence in `ws_canvas_edit_error_text()`.
- The route's description and `of` list (`api_canvas.php`), the assistants' tool text (`canvas_ai.php`) and the read (`ws_canvas_read()`) follow in the same PR, with a test in `tests/workspace_agent_canvas_*_test.php` and its topic file here.
- A new tool an agent makes in a channel (beside the canvas) is an entry of `ws_channel_tools()`: Claude's and the channel agents' instructions read it (`channel-tools-list.md`).
