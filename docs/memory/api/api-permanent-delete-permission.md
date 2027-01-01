---
name: api-permanent-delete-permission
description: An application connected by sign-in deletes for good only with the permission records:delete_permanently; without it permanent=true goes to the Recycle Bin and the answer says so (#24256)
---

## Who may delete for good over the API?
- An application connected by sign-in (`api_devices.oauth_client_id > 0`, the measure of `pg_mcp_money_open()`) only with `records:delete_permanently`, "Delete for good". An application key and a team devices session are not asked for it.
- Owner (2027-01-01): "kalıcı izinlerde olmalı" (it should be in the permanent permissions), for this version right away. Why: the connecting application's own approval question is not relied on, as "allow all" silences it; the protection stands on our side. A tool of its own was weighed and dropped for that reason (architect).
- The permission opens no route: the record's write permission (`products:write`, `pages:write`) is asked as before.

## What happens without it?
- `permanent` true becomes false: the record goes to the Recycle Bin, `deleted` false, `recycled` true, and `warnings` says that it still stands there and how it is deleted for good. A dry run says the same.
- Already in the bin: 409 `already_recycled`, with the sentence that it stays there. A site without a bin: 409 `recycle_bin_unavailable`, without the advice to send `permanent=true`.
- MCP tools do not show the field (`pg_mcp_tool_from_route()`); sent anyway it is read as above. So a route's `description` never speaks of `permanent`; the field's own description does, and `details` (OpenAPI only) names the permission.

## Where does the rule stand?
- `api_permanent_gate()` (`includes/api/permanent_delete.php`), the last line of `api_validate_input()`: REST, batch and both MCP addresses pass it, and the value is the one the route's validation read. Never a second reader, never a list of routes: a route that declares a bool `permanent` falls under it.
- Today `products.delete`, `product_groups.delete`, `pages.delete`, `short_links.delete` and their `_post` twins. A route that always deletes past the bin has no such field and is not touched.

## What is a permission of one kind of application?
- `'kind' => 'oauth'` on its group in `api_scope_groups()`, said there alone. `api_scope_groups($kind)` is what a screen of one kind draws; `api_scopes_for_kind()` is what every write of `api_apps.scopes` passes, so one sent by hand is not stored on a key.
- Application Access has one picker for every kind: the row carries `data-only-kind`, and `pgAppAccess.setKind()` shows, counts and posts it for that kind alone. The assistants' permission window draws `api_scope_groups('server')`.

## Who gets it, and when?
- Nobody by itself. After the update the deletions of existing connections go to the bin. An administrator gives it to the site's sign-in application; then the person connects again and ticks it. No preset ticks it, "All" and "Change records too" neither, and no write permission brings it. `'by_hand' => true` on its group keeps it out of "All write" and of an area's rail in Application Access, which still stand at Write without it.
- Stored in the same JSON lists as every permission: no column.

## Where is it tested?
- `tests/api_permanent_delete_test.php`. On a sandbox (2027-01-01): the four routes, dry and real, on `mcp.php` and `mcp_compact.php`, and a short link over REST, for a connection with and without it and a key; each of the four came back whole from the panel's bin.

Related: docs/memory/api/api-plugin-scopes.md, docs/memory/api/api-oauth-consent-presets.md, docs/memory/api/api-catalogue-writes.md, docs/memory/api/mcp-compact-list.md
