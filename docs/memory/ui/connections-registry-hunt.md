---
name: connections-registry-hunt
description: Bug hunt of the Connections list (December 2026, #16982): ActivityPub and MCP connector states, product names translated as words, the way back to the list
module: connections_screen
---

## Which area was it?
- `includes/fn/connections_registry.php`, `includes/fn/connections_screen.php` and the list part of `connections.php` (rows, states, groups, counts, search, filter, fold, drawers' rows, the link from a row, the way back). The service pages were not read: each had its own hunt.

## What was fixed?
- ActivityPub always read Not connected: `pg_ap_enabled()` lives in `includes/fn/activitypub.php`, which `functions.php` does not load, so the reader was undefined on the list. `pg_connections_screen_reader_file()` names the module of such a reader; `pg_connections_screen_facts()` loads it before calling. A test calls every `reader` row where the list reads it.
- A ready-made MCP connector's row read Connected once its server was added, even turned off or never signed in. `pg_connections_screen_mcp_state()` reads it as the server card does: Off while turned off; for an OAuth server Not connected until the site signs in, Needs attention once that sign-in ended (the newest site account of `mcp_<id>`, from the accounts already read); else Connected.
- A service's page led back to the plain list: its "Connections" breadcrumb dropped the search, the state filter and the row's place. A row's link carries `q` and `state` (`pg_connections_screen_row_url()`); the breadcrumb is `pg_connections_screen_list_url()` with `#connections-group-<group>` (`providers` on Google's and Microsoft's pages). After a write the page's address no longer holds them; the group anchor stays.
- In Turkish, Sage read "Adaçayı" (the herb) and the Linear connector "Doğrusal": every name went through `lang()`, which met a common word. Only the descriptive names of `pg_connections_screen_name_translated()` are translated (`pg_connections_screen_name()`, on the rows, "Where it is used" and the attention block); a product's name is drawn as it is.

## What read clean?
- Every reader of the registry: payment gateways and drivers, labels, carriers, sign-in, ad conversions, Google reviews, AI keys, Cloudflare, form spam, Mailchimp (`MAILCHIMP` needs a key to be saved on), IndexNow, Translation, the licence key, the e-document driver, marketplaces (paused or in error read Off), chat targets.
- Gates: a row by its place and its `found_at`, AI rows by the assistants' category, Cloudflare for an administrator, a tool only while its screen is in the user's tools (Marketplaces needs Ecommerce), Search Console for a manager.
- Counts: each segment counts the search's rows, Off under Not connected, no state only under All; a group's count is its rows shown. The fold, the mail routes folded into one row, the search's letter folding, the empty list's cause, `from=` and the legacy return parameters.
- Facts read once; readers that query run once a row (about thirty small reads), none outside.

## What was left?
- The Account providers rows of Amazon, eBay, eBay (sandbox), Etsy and TikTok Shop show to every manager, Ecommerce on or off, and their drawers save the application: a gate question, issue #16983.
- Xero and QuickBooks rows have no `found_at`, so a manager who may not open Accounting sees them; their pages show only Status and Where it is used to that viewer.
- The empty list's "Clear search" also clears the state filter, and shows when nothing was searched.

Tests: `tests/connections_registry_hunt_test.php`.

Related: docs/memory/ui/connections-screen-layout.md, docs/memory/api/connections-registry.md, docs/memory/workflow/bug-hunt.md
