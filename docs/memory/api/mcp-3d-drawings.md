---
name: mcp-3d-drawings
description: 3D drawings over MCP: tools and parameters listed only while the site makes them (needs, mcp_with), the draft's look as a picture in the tool's answer (mcp_look), the size budgets
---

## When are the 3D tools listed? (#21312)
- `files_drawings_3d_guide`, `…_3d_drafts_create`, `…_get`, `…_picture` while `pg_drawing_3d_offered()`; the parameters `drawing` and `operations` of the canvas and file tools with them. Off: `tools/list` has no word of 3D, a call by name is an unknown tool, REST answers 403 `drawing_off`.
- A route or a parameter says `'needs' => 'drawing_3d'`; `'mcp_with' => array('drawing_3d' => array('description' or a parameter => text))` adds words to a tool only then. `pg_mcp_route_on_site()` reads both, with the modules of `pg_agent_guide_modules_on()`; any module named there can be used so. The OpenAPI document always shows all of it.

## How does the model see a draft?
- The route's `'mcp_look'` names a function that gives the picture of the answer (`api_file_drawing_3d_look()`); `pg_mcp_tool_answer()` puts it after the text as a block `type: image` (JPEG, about 14,000 letters), at most 256 KB. The three draft tools alone have one.

## What does a tool's text have to fit into?
- 600 letters of description and 4,096 bytes, measured with every module on (`tests/mcp_tool_budget_test.php`). `workspace_messages_canvas_edit` stands within 80 bytes of it: a new operation needs a shorter line elsewhere.

Related: docs/memory/api/api-3d-drawings.md, docs/memory/api/api-3d-channel-canvas.md, docs/memory/api/agent-guide-engine.md
