---
name: connections-marketplace-provider-gate
description: The Account providers of the marketplaces (Amazon, eBay, eBay sandbox, Etsy, TikTok Shop) keep the gate of System tools › Marketplaces on Connections and connect.php (#16983)
module: connections_screen
---

## Which providers carry a gate?
- Amazon, eBay, eBay (sandbox), Etsy and TikTok Shop: `pg_connections_provider_place()` answers `marketplace_settings.php`. Every other provider (Google, Microsoft, GitHub, Dropbox, Xero, QuickBooks) answers '' and stays open to a manager.
- Architect (2026-12-19, agent channel message 4490): the marketplace providers carry the gate of System tools › Marketplaces in the list, the drawer, the writes and the address called back after connecting; a refused write gets the usual access-denied answer; existing connections and applications are not touched, no data step.

## How is the gate asked?
- `pg_connections_provider_may_use()` asks `pg_connections_screen_may_see()` for that place, the same question as the Marketplaces group's rows: the Marketplaces tool is in the user's tools (`pg_connections_user_tools()`, from `pg_settings_tool_groups()`), which lists it only while Ecommerce is on.
- For a manager `validate_ecommerce_access()` always passes (role < 3), so Ecommerce switched off is what closes it on Connections.

## Where does it apply?
- `connections.php` filters `$providers` once (`pg_connections_screen_providers_for()`): the row, its drawer, the search, the counts and the attention block leave such a provider out.
- The writes `save_app`, `check` and `disconnect` call `pg_connections_provider_gate()` first: "Access denied", logged as access denied to commerce.
- `connect.php`: the connect and paste POST, and the callback GET (the provider of the pending state), ask the same gate.

## What was left?
- Xero and QuickBooks rows have no `found_at`, so a manager who may not open Accounting sees them (`connections-registry-hunt.md`); not part of this fix.

Tests: `tests/connections_marketplace_gate_test.php`.

Related: docs/memory/ui/connections-screen-layout.md, docs/memory/ui/connections-registry-hunt.md, docs/memory/api/connections-registry.md
