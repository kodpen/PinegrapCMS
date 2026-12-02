---
name: dashboard-v2-markets-card
description: New dashboard Marketplaces card (DG8): screen gate, none without an account, queue waiting and failed, account rows with state and orders today, reads shared with marketplace_settings.php
module: marketplace_status
---

## Where is it?
- Card id `markets`, title "Marketplaces", `bi-shop`, category Ecommerce after Customers, width S, no period, no compare. Gallery line "Each marketplace account, whether it works, its orders today and the queue", sketch `boxes`, NEW. In no preset. Plan step DG8 of `dashboard-card-gallery`.
- `includes/dashboard/v2/cards/markets.php` (`pg_dashboard_v2_card_markets()`, pure `pg_dashboard_v2_markets_view()`), renderer `pgDash.renderers.markets` in `assets/js/pg_dash_cards_shop.js` (the shop list and its toned tags, `.pg-dash-markets`).

## Who is offered it?
- Gate `markets`, `pg_dashboard_v2_markets_gate()`: the Marketplaces screen's access (manager and above: `validate_area_access('manager')`, then commerce), while commerce is on, `pg_marketplace_status_ready()` finds the tables and at least one account exists. No account: not offered.

## Which reads are shared with the screen?
- `includes/fn/marketplace_status.php`, loaded by the screen and the card, not by `functions.php`: `pg_marketplace_queue_counts($account_id)` (the screen's inline count by status, `0` for every account; a leased row stays "waiting"), `pg_marketplace_last_run()` (`config.marketplace_sync_last_run`), `pg_marketplace_ago()` (the screen's `mp_settings_ago()` now calls it). The screen's numbers are unchanged.
- The card's own: `pg_marketplace_account_rows($limit)` (no credentials; in error first, then by name, five, `PG_DASHBOARD_V2_MARKETS_ROWS`), `pg_marketplace_orders_since($midnight)` (orders by `orders.order_date` joined to `marketplace_order_map.order_id`, an order split into packages counted once), `pg_marketplace_account_state()`.

## What does it show?
- Tiles: "Waiting to send" (queue `waiting`, warn tone above 0) and "Failed" (queue `failed`, bad tone above 0), every account.
- A row an account, linking `marketplace_settings.php?account=<id>`: name; under it "N orders today", or for one in error "worked 3 hours ago" (`last_success`) or "not tried yet". Tag: "Error" (bad) while `last_error` is set or the status is `error` (the screen prints that error in red; it is the row's title), "Paused", else "Working" (good).
- Foot: "Last run …" (none before the first run) and "Marketplaces".

## Tests?
- `tests/dashboard_v2_customers_markets_cards_test.php` (entry, gate, no account, view and its bound, the shared reads against the screen).

Related: docs/memory/ui/dashboard-v2-customers-card.md, docs/memory/commerce/marketplace-outbound-layer.md, docs/memory/ui/marketplace-settings-layout.md
