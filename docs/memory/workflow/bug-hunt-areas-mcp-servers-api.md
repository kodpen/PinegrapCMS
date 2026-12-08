---
name: bug-hunt-areas-mcp-servers-api
description: Bug hunt of the MCP servers routes of the external API (api_mcp.php, 2026-12-08): approve that turned a tool on unasked, an OAuth add that hid a failed sign-in setup; what read clean
---

## Which area was it?
- `includes/workspace/api_mcp.php` (the /workspace/mcp-servers routes: catalogue, list, probe, create, refresh, tools) and what it calls in `mcp.php` and `mcp_catalogue.php`: `ws_mcp_save_check()`, `ws_mcp_save()`, `ws_mcp_tools_check()`, `ws_mcp_refresh_check()`, `ws_mcp_refresh_tools()`, `ws_mcp_server_state()`, `ws_mcp_probe_address()`, `ws_mcp_url_key()`, `ws_mcp_alias_free()`.
- `includes/workspace/api.php` (the route table) was held by open PRs and left unchanged.

## What was fixed?
- POST /workspace/mcp-servers/{id}/tools with rule `approve` on a "Not said" tool of a server without OAuth saved it `auto_declared`: declared read-only and run with no approval, the opposite of what was asked. `ws_mcp_tools_check()` now puts it under `refused` (422 in the API); `on` still declares it. The card never sends `approve` there, so the card is unchanged.
- POST /workspace/mcp-servers with auth `oauth` answered 201 with `read` null even when `ws_mcp_oauth_setup()` failed (no encryption key, a service that does not register the site); the caller learnt it only when Connect failed. `ws_api_mcp_oauth_read()` (pure) now gives `read.ok` false with the setup's reason; a setup that worked still gives `read` null.

## What read clean?
- Administrators only and no assistant key on list, probe, create, refresh and tools; 503 before the schema; every write stopped by dry_run after its check and before any server is asked.
- No credential in any answer; the address compared by `ws_mcp_url_key()`; 409 for an address already added or a full site; the alias taken from the host and made free; the tools route keeps the rules it does not name; unknown names are 422; the state and checklist are the card's.

## What was left, and why?
- The route descriptions of create and tools in `api.php` do not yet say that `read` carries a failed sign-in setup, or that `approve` is 422 without OAuth: the file was held by open PRs.
- GET /workspace/mcp-servers/catalogue does not refuse an assistant's key as the other routes do: it lists only the bundled connectors and which are added, no credential, so it was not treated as a fault.
- A refresh with the administrator's own OAuth account that fails leaves `state` as it was (`ws_mcp_remember()` keeps a person's errors off the row), as the earlier hunt's conversation rule says.

## How is it checked?
- `tests/workspace_mcp_servers_api_test.php` (red first); `tests/workspace_mcp_test.php` and `tests/workspace_api_test.php` still pass. No sandbox run: no panel screen changed.

Related: docs/memory/workspace/workspace-mcp-servers-api.md, docs/memory/workflow/bug-hunt-areas-workspace-mcp-servers.md, docs/memory/workflow/bug-hunt.md
