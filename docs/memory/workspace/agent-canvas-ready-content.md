---
name: agent-canvas-ready-content
description: An agent's canvas from a design file (.pptx, design and pages), Tabler icons (tabler:<name>), text styles (preset), GET workspace/canvas/styles: site colours, font pairs (GO9, #14576)
---

## How does an agent open a design file as a canvas?
- `POST /workspace/channels/{id}/canvases` with `design`: the id of a message of this channel carrying a `.pptx`; `pages` optional (page numbers from 1, every page when left out, at most the scene limit of `agent-canvas-scenes.md`). Another of svg, template, layout, chart beside it is refused (422 on `svg`).
- Read by the Artifact Canvas's own reader (`pg_image_editor_design_read()`); the pages become scenes in page order, the first open, one page a canvas without scenes (`ws_canvas_design_doc()`, twin of `designScenes()` in `pg_image_editor_design.js`, compared under Node).
- Pictures are kept as files in the canvas file's folder by `pg_image_editor_design_keep_pages()`, shared with the panel's `design_file` action; it runs after the message is posted (inside `ws_api_as_owner()`, for the Site Log name), a dry run keeps nothing.
- The answer adds `design`: `pages`, `count`, `truncated`, `texts`, `pictures`, `shapes`, `fonts` [{family, stand_in}], `left` (kind => count) (`ws_canvas_design_report()`).
- 422 on `design`: no `.pptx` of this channel, or the reader's refusal; 422 on `pages`: a page the file lacks, or more pages than scenes. Code: `includes/workspace/canvas_design.php`.

## How does an agent add a Tabler icon?
- An `add` of type `icon` with `icon` `tabler:<name>` or `ti-<name>`; a bare name stays a Bootstrap icon. No `set` field: the edit tool is at the MCP size budget (`api/mcp-tool-budget.md`). The list is the Sticker tool's `assets/canvas/tabler-icons/icons.json`, checked as `M.tablerIcons()`.
- The layer is `M.tablerLayer()`'s: type `svg`, kind `path`, `tabler` the name, `vb` 24 x 24, a fifth of the board's shorter side, colour `#212529`, `stroke` 0.5 to 3 in steps of 0.25 (2 when left out).
- `style` on it takes `color`, `stroke` (written into its markup as `M.tablerRepaint()`) and `opacity`; anything else is `style`. The read gives `tabler` on the layer. Code: `includes/workspace/canvas_tabler.php`.

## What are the text styles and GET /workspace/canvas/styles?
- An `add` of type `text` takes `preset` `heading`, `subheading` or `body` (the Text panel's "Add a heading" and its siblings, `M.textPreset()`): size a share of the shorter side (never under 12), weight, line height, centred; the operation's own look goes over it. Another word is refused (`preset`).
- `GET /workspace/canvas/styles` (`workspace:read`, an MCP tool): `colors` from the panel's `site_colors` action, `text_styles` (preset, label, size_share, weight, lineHeight), `font_pairs` (twelve, checked as `M.fontPairs()`, each part's font `g:<family>` and sample words in the site's language). Code: `includes/workspace/canvas_styles.php`.

## Which of these are MCP tools?
- All: the styles read, and the design file as the agent's own canvas, like the route's other kinds. None is an own-words write (`api/api-mcp-no-tool-routes.md`).

## What is not there yet?
- A stock photo placed from Unsplash or Openverse with its credit line: the panel searches both from the browser only (`pg_image_editor_unsplash.js`, `pg_image_editor_openverse.js`), so the API needs a server-side search first; left by GO9's first PR.
- Tests: `tests/workspace_agent_canvas_ready_test.php`.
