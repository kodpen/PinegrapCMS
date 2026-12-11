---
name: api-makes-media
description: The 'makes_media' route mark (the voice message): no tool that makes a picture, video or sound with an AI model for an OAuth connection over MCP, refused by name with makes_media_closed
---

## What does `'makes_media' => true` mean, and who loses the tool?
- A route that makes a picture, a video or a sound with an AI model: now only `workspace.messages.voice` (the voice message, `workspace/workspace-voice-message-route.md`). Owner (2026-12-11), decisions list product part 210; step KS5b.
- Closed to the same callers as a money route: `pg_mcp_routes_for(…, $money = false)` drops it through `pg_mcp_route_closed_to_sign_in()` (either mark), on `mcp.php` and `mcp_compact.php` alike, and `api_guide_route_ids_for()` names it no more.
- Called by name anyway it is refused with 403 `makes_media_closed`, "…a person does it in the Workspace." (`pg_mcp_media_closed_refusal()`, English like every MCP refusal). `pg_mcp_closed_tool_refusal()` picks the refusal by mark, null for an open or unknown name; tools/call and `pg_mcp_compact_target()` read it through `pg_mcp_caller_closed_tool_refusal()`.
- Unlike a money tool it is no own-name tool: an application key and a team devices session run it through `tools_write` on the compact address, as before.
- Why: Claude's connector form asks that the server makes no media with an AI model (`claude-connector-form-open.md`). Up to 2026.11.x a sign-in connection could send a voice message.
- `tests/api_plugin_scopes_test.php` pins the marked list and the refusal; a later route that makes media takes the mark.

## What is unchanged?
- The REST API (`integration.php`), the panel, the consent screen and the scopes: the mark is read only by the MCP server. `api_plugin_scopes()` still offers `workspace:write`.

Related: docs/memory/api/api-plugin-scopes.md, docs/memory/api/claude-connector-form-open.md, docs/memory/workspace/workspace-voice-message-route.md, docs/memory/workflow/decisions-made-product-210.md
