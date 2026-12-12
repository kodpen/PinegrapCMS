---
name: sign-in-closed-tools-hunt
description: Bug hunt of what a sign-in connection reaches over MCP after KS1-KS5b (2026-12-12): money and media gate, skills, voice tool, connection guide; nothing to fix, what read clean
---

## What was read?
- The plan's code after steps KS1 to KS5b (`plans/claude-site-skills-steps*.md`): what an OAuth connection issued for `mcp` is offered and refused on `mcp.php` and the compact address. The earlier hunt `mcp-skills-hunt.md` and the KS3 run `claude-connector-tool-run.md` were not read again.
- The connector form of KS5 is Anthropic's directory form, not a panel screen: there is no Pinegrap screen of it to open.

## What read clean?
- `includes/mcp/tools.php`: `pg_mcp_routes_for()` drops routes marked `moves_money` or `makes_media` for a sign-in caller; `pg_mcp_closed_tool_refusal()` answers 403 `moves_money_closed` or `makes_media_closed` by own name, through `tools_read` and `tools_write`; `tools_describe` names a closed tool unknown; the compact list adds only money tools, never for a sign-in caller.
- `includes/api/resources/guide.php`: the guide names neither kind to a sign-in caller.
- Every write route offered over MCP, listed with its mark: the 16 `moves_money` routes, the two `moves_money_path` ERP routes (`erp_api_till_path_gate()` in their handlers) and `workspace.messages.voice` as the only `makes_media` route. No other route calls the speech service or an image model: canvas photos are stock (Openverse, Unsplash).
- `ws_api_messages_voice()`: the target, post right, Claude's hold and the dry run stop before the speech service.
- The skill texts: every backticked tool exists and every argument named after it is one of its params.
- `ws_voice_answer_spoken()` (an answer to a recording is spoken) is reached from `workspace.claude.requests.answer`, which is `'mcp' => false`, from Pinegrap AI and from an MCP agent: never by a sign-in connection.
- The voice lines of `ws_channel_tools()` go to Claude's routine and to channel agents, which call with an application key, where the tool stays open.
- The MCP with sign-in guide of Application Access (`includes/api/app_guides.php`) and `pg_oauth_claude_connect_link()`.

## What was left?
- `tests/mcp_test.php` run alone (`php tools/test.php mcp`) still fails `test_mcp_tool_from_route` on the "Guide: store." line; the full run passes.

Related: docs/memory/api/mcp-skills-hunt.md, docs/memory/api/api-plugin-scopes.md, docs/memory/api/api-makes-media.md, docs/memory/api/claude-connector-tool-run.md
