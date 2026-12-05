---
name: bug-hunt-areas-api-canvases
description: The bug hunt of the Workspace canvases in the external API and MCP (includes/workspace/api_canvases.php, #13656): what it fixed and what read clean
---

## Which area did this hunt read?
- `includes/workspace/api_canvases.php` (the canvas card with its parts as one thing: GET, tables bind/unbind, page and drawing put, version restore, undo, table choices) and `tests/workspace_canvas_api_test.php`, with the helpers it calls in `canvas_parts.php`, `canvas_tables.php`, `canvas_card.php`, `api_canvas.php`, `api_page.php`.

## What did it fix (#13656)?
- Claude's key and bound tables: GET /workspace/canvases/{id} (and every write's answer) gave the name and row count of a bound table Claude's key does not reach (`ws_api_wtable_reachable()`), and binding such a table was accepted. Now nameless (`reached` false) and the bind answers 404 not_found, as the table routes do.
- Claude's write hold: binding, taking off a table and putting a version back skipped `ws_api_claude_write_hold()`; `ws_api_canvas_one_write_target()` now holds Claude's own key to the channel of a running request for every canvas write.
- The dry run of binding a table not yet bound said `would: updated`; now `created` (`ws_api_canvas_bind_would()`).

## What read clean?
- The one list of versions (`ws_canvas_versions_merge()`), part file picking, version 0 adding a part and the race on `ws_canvas_part_add()`, the 409 version checks of page and drawing put, restore's checks and dry run, undo's person-only gate and line check, table choices narrowed to the key's reach, unbind's rule for a table nobody reaches.
