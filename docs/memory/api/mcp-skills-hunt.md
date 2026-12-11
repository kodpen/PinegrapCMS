---
name: mcp-skills-hunt
description: Bug hunt of the skills served over MCP and the connector tools (2026-12-11): what was fixed, what read clean, what was left (issue #14996)
---

## What was fixed?
- `gift_cards.delete_post`, the POST twin of `gift_cards.delete`, lacked `'moves_money' => true`, so a sign-in connection with `gift_cards:write` could delete a gift card over MCP. Marked; `tests/api_plugin_scopes_test.php` now fails for any route running a marked route's handler without the mark (`api-plugin-scopes.md`).
- The guide over MCP named the store's money tools as callable to an OAuth connection that was refused them (`agent-guide-tools-by-scope.md`).
- The compact address's opening instructions told an OAuth connection that money tools are listed by name (`mcp-compact-list.md`).
- Skill texts: `orders_list` lists the oldest first, so `site-tour` and `orders` now ask for `sort` "placed_desc" for the latest orders; `pages` gave `pages_list`'s `search` (the site-search flag, true or false) as an alternative to the text `q`. Test: `tests/mcp_skills_test.php`.

## What read clean?
- `includes/mcp/skills.php`: the registry, the offer rule by route id, the entry, digest and size, skills/list and skills/get answers, the skill:// read, the compact address serving none.
- The money gate in `includes/mcp/tools.php`: `pg_mcp_routes_for()`, `pg_mcp_money_open()` on the device row's `oauth_client_id`, the refusal on both addresses, the compact list and `tools_read`/`tools_write`; resources and prompts read the same route list.
- Every tool and argument the nine skill texts name exists with that meaning (orders, pages and site-tour aside, above); every guide topic they name exists.

## What was left?
- #14996: `erp_expenses_create` with `cash_account_id` and `erp_expenses_cancel` of a paid expense move money in a till, yet carry no money mark; closing only that path or the whole route is the architect's question.
- `tests/mcp_test.php` run alone fails `test_mcp_tool_from_route` ("Guide: store." added to the description); it passes in the full run CI makes.

Related: docs/memory/api/mcp-skills.md, docs/memory/api/api-plugin-scopes.md, docs/memory/api/agent-guide-tools-by-scope.md, docs/memory/api/mcp-compact-list.md
