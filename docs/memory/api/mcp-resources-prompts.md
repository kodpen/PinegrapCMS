---
name: mcp-resources-prompts
description: MCP resources (pinegrap://workspace/my-day, channels/{id}/context and /customer, refs/{type}/{id}, forms/{id}/fields) read by their GET routes; prompts; who sees them, errors, caching
---

## Which resources are there, and how is one read?
- `pg_mcp_resource_kinds()` (`includes/mcp/resources.php`): `pinegrap://workspace/my-day` (GET /workspace/my-day), templates `…/channels/{id}/context` (GET /workspace/channels/{id}/context), `…/channels/{id}/customer` (GET …/customer, #1970) `…/refs/{type}/{id}` (GET /workspace/refs?type=&id=) and `pinegrap://forms/{id}/fields` (`mcp-form-guidance.md`).
- `pinegrap://workspace/canvas-guide` over GET /workspace/canvas/guide, and its prompt: `workspace/agent-canvas-guide.md`. A template variable is the route parameter of that name, path or query.
- A read runs the route through `pg_mcp_route_run()`, the runner of tools/call (scope, `api_validate_input()`, handler, `api_send_hook()`): scope, OAuth ceiling, rights, channel membership and Claude's channel gate are the tool's (record refs too: workspace/workspace-claude-key-reads.md). Result: one text item, `application/json`, the route's JSON body, `uri` as sent.
- A new resource is a row there over a GET route; `test_mcp_resources_templates_match_their_routes` checks its variables are route parameters and the required ones come from the URI.

## Who sees which resource?
- Listed and readable only while its route is one of the caller's tools (`pg_mcp_routes_for()`: offered, not `'mcp' => false`, in the caller's scopes). Giving a route `'mcp' => false` takes its resource and the prompts that need it away.

## How is a uri matched?
- `pg_mcp_resource_parse()`: scheme and host in any case, the path as written; id `[1-9][0-9]{0,17}`, type `[a-z][a-z_]{0,31}`; no query, fragment, extra part or percent-decoding (`%35` is not 5); 512 bytes at most.

## Which errors and cache hints?
- A uri that names nothing, a route not offered or out of scope, any 4xx of the route: "Resource not found", -32602 in 2026-07-28 (its spec), -32002 before; `data.uri`, and `data.error` = the route's error object exactly as the tool shows it, its code included: Claude's key gets 403 `forbidden` for a channel it may not be asked in and 404 `not_found` for a missing one, as over the tool and REST. 5xx, or a 2xx body JSON cannot hold (INF, NAN): -32603; a broken byte is U+FFFD (`api-response-json-encoding.md`). No uri: -32602. HTTP 200.
- 2026-07-28: `Mcp-Name` carries the uri on resources/read and is required; `=?base64?…?=` values are decoded before the compare (`pg_mcp_header_name_decode()`), tool and prompt names too.
- 2026-07-28 caching (`pg_mcp_cache_hints()`): lists `ttlMs` 300000, reads 0, `cacheScope` private. No subscriptions; `listChanged` false.
- Nothing is paged (no `nextCursor`), so a cursor (other than null or '') on any list is -32602 "Invalid params: unknown cursor." in both generations (`pg_mcp_list_answer()`); before, the whole list came back.

## Which prompts are there?
- `includes/mcp/prompts.php`: `channel_summary` (channel_id required), `weekly_report` (channel_id optional), `blog_post` (`mcp-form-guidance.md`), `canvas_chart`, `design_change` (`agent-guide-designer.md`), offered while their `needs` are readable.
- channel_summary runs the context route: on a 2xx that is JSON the context follows as a second message, an embedded resource; otherwise text only. `embed.fixed`: set variables. weekly_report names my-day, `workspace_tasks_list` for what was done, the channel; embeds nothing (`mcp-prompts-hunt.md`).
- English texts naming each resource and its tool, ending with `pg_ai_prompt_rules('assistant')`. Unknown prompt or argument, a missing one, an id that is not a positive whole number: -32602.

## Where is it tested?
- `tests/mcp_resources_test.php`. The decisions are pure functions it runs: `pg_mcp_list_answer()`, `pg_mcp_resource_target()` (before the route), `pg_mcp_resource_answer()` (after it), `pg_mcp_prompt_embedded()` (2xx only); request functions only write what they return.
