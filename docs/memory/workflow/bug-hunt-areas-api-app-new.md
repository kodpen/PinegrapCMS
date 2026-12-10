---
name: bug-hunt-areas-api-app-new
description: The bug hunt of Application Access's New application sheet and the external API's dry run (2026-12-10): one fault fixed (a REST rehearsal emptied the page cache), what was read clean
module: page_cache
---

## Which area was hunted?
- `includes/api/app_new_view.php` (the three-step drawer), `includes/api/app_templates.php` (the starting points), the create branch of `api_settings.php` and the sheet's script there, step 3 (`api_app_connect_step()`, `api_app_new_connect_html()` in `includes/api/app_drawer_view.php`), `api_app_create()`, the agent and mail parts it calls.
- `includes/api/dry_run.php`, the router's use of it (`api_run()`), the MCP runner (`pg_mcp_route_run()`), and every handler's `api_dry_run_stop()` placement, scanned for writes or foreseeable refusals below the stop.

## What did the hunt fix?
- A REST call with `X-Dry-Run: true` or `?dry_run=true` answers 200 and writes nothing, yet `init.php` counted it as an API write and raised the page cache generation: an integration rehearsing its calls emptied every stored page. `pg_page_cache_request_dirties()` now takes the rehearsal (`pg_page_cache_api_rehearsal()`), as the MCP path already did (`platform/page-cache-invalidation.md`).

## Which issues did it open?
- None.

## What was read clean?
- Dry run: header and query read by one rule, a body field `dry_run` refused as unknown, the flag read once per request (MCP runs one tool per request, so the cached flag is the tool's), idempotency skipped, `dry_run_unsupported` before validation. No handler writes, announces or logs above its stop; the refusals below a stop are write-time races (a slot taken, a row changed meanwhile).
- Sheet: a new starting point resets every row (None is the empty value), the picker's counts follow by the click listener, the sign-in card opens the served OAuth application, the posted `start` decides the kind, the length, address and rate checks before any write, the one-time values read once from the session and removed, step 3 escapes the name and the card's words.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/application-access-new-sheet.md, docs/memory/api/api-dry-run.md
