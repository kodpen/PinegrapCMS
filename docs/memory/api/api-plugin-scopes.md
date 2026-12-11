---
name: api-plugin-scopes
description: The 'moves_money' route mark: never an MCP tool for an OAuth connection, own-name only on the compact address, kept out of api_plugin_scopes(); the marked routes and the tests
---

## What does `'moves_money' => true` mean?
- A route row that moves money or makes a cost: a refund, a carrier label, a counter sale with its payment, a gift card or store credit, a till/bank/cheque movement, a commission marked paid, a subscription charged again.
- Read at run time by the MCP server (`pg_mcp_route_moves_money()`, `includes/mcp/tools.php`) and by `tests/api_plugin_scopes_test.php`; a new route of that kind gets the mark (comment at the top of `includes/api/schema.php`).

## Who is offered a marked route over MCP?
- Never an OAuth connection (its `api_devices` row has `oauth_client_id > 0`), whichever app holds it, whatever was ticked: `pg_mcp_money_open($device)` is false, so `pg_mcp_routes_for(…, $money = false)` drops every marked route. It is then no tool, resource or prompt, on `mcp.php` and on `mcp_compact.php` alike. Owner (2026-12-10), decisions list product part 202.
- Called by name anyway (tools/call, or `tools_read`/`tools_write` on the compact address) it is refused as a tool result with `isError`: 403 `moves_money_closed`, "…the person does it in the site's panel." (plain English, as every MCP refusal; `api-mcp-server.md`). `pg_mcp_money_tool_closed()` decides it: only a marked route the caller's scopes would cover; another name stays an unknown tool.
- An application key and a team devices session keep the marked routes: on the full list as any tool, on the compact list under their own name and refused through `tools_write` with `tool_moves_money` (`mcp-compact-list.md`).
- Unchanged: the REST API (`integration.php`) answers a marked route to every caller its scope allows; the consent screen ticks no record write (`api-oauth-consent-presets.md`).
- Why: Claude's directory accepts no connector that transfers money (`claude-connector-form.md`). Symptom before (up to 2026.11.x): a sign-in connection with `orders:write` or `gift_cards:write` ticked could refund, buy a label or issue a gift card through MCP. Built in step KS2; tested in `tests/mcp_compact_test.php`.
- Marked: `returns.update`, `orders.labels.create`, `orders.create`, `gift_cards.create/update/delete` and its POST twin `gift_cards.delete_post`, `customers.credit.issue/void`, `customers.subscriptions.resume`, `commissions.update`, `erp.cash_transfers.create`, `erp.cheques.create/step`, `erp.expenses.pay`, `erp.receipts.create/cancel`. The test pins this list, so a mark cannot be dropped in silence, and fails for any route that runs a marked route's handler without the mark: the twin lacked it until the hunt of the skills over MCP, so a sign-in connection with `gift_cards:write` could still delete a gift card over MCP.

## What is `api_plugin_scopes()`?
- In `includes/api/scopes.php`: every group's read except `api_assistant_scopes_left_out()`, plus the writes of `api_plugin_writes()` (bookings, calendars, campaigns, comments, contact groups, erp, files, forms, inventory, offers, pages, products, store, tasks, translations, workspace, and `workspace:mail_send`).
- Never in it: `orders:write`, `gift_cards:write`, `erp_cash:write`, `commissions:write`, `customers:write`, `webhooks:manage`, `account:write`, `users:write`.
- The test fails when a marked route sits under a scope of the set; it builds the scope groups from the routes, so module scopes count without a database.

## What does it not do?
- It is a definition: the consent screen, its presets and the token are unchanged; the person still ticks every write by hand (`api-oauth-consent-presets.md`). A consent-screen opt-in for money routes is not built (architect, 2026-11-14, msg 2493), and over MCP a sign-in connection is offered none whatever it ticks (above).
- The plugin's skills and README name this set (CB3).

## What else does the test guard?
- Every offered tool name fits 64 characters (Claude's directory policy) and no two routes become one tool name, since `pg_mcp_routes_for()` keeps only the first.

Related: docs/memory/api/claude-plugin-tool-check.md, docs/memory/api/api-mcp-server.md, docs/memory/api/mcp-compact-list.md
