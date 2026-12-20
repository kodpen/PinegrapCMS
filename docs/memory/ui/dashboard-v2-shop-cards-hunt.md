---
name: dashboard-v2-shop-cards-hunt
description: Bug hunt of the new dashboard's shop cards (Ecommerce Summary, Sales Map, Orders, Offers, Exchange rates, Marketplaces, 2026-12-20): what was fixed, what read clean, what was left
---

## Which area was it?
- `includes/dashboard/v2/cards/` shop.php (with its Stock part), salesmap.php, orders.php, offers.php, fx.php, markets.php, their gates in cards.php and their renderers in `assets/js/pg_dash_cards_shop.js`. Not the Operations Desk (`dashboard-operations-desk-hunt.md`).
- A code read with unit tests (`tests/dashboard_v2_shop_cards_hunt_test.php`), PR #17112.

## What was fixed?
- Ecommerce Summary: the change compared today so far (and the last day of 7 or 30 days) with the whole day before, so the card read "down" every morning. The window compared with now stops at the same time of day (`pg_dashboard_v2_shop_windows()` takes `$now`), as the Visitor Summaries card does by the hour.
- Orders: a market order's total was printed with the base symbol (€50,00 read ₺50,00). The row now names the charged currency, its symbol from `currencies`, else the code after the figure.
- Orders: an order of downloads or services alone read "Not shipped yet" in the warn tone for ever. An order with no line to ship (`order_items.ship_to_id` 0) has no shipping state.

## What read clean?
- Gates: `shop_summary`, `shop_reports`, `shop`, `markets` all need commerce on; each link opens only for the right it needs (reports for the ready reports, `manage_ecommerce` for orders, products, offers, currencies; manager for Marketplaces). `$user['manage_ecommerce']` is a boolean from `validate_user()`, so `!empty()` reads it right.
- Summary sums: complete or exported orders of every type in base (`pg_order_base_sql()`); a compare of 0 shows no change; the list link for a person without the reports opens on complete or exported (the list's default after `reset=true`).
- Sales map: the 30 days match its ready report's 30; steps, codes and links were hunted in #13328, #13388, #13455.
- Offers: rows, days left (UTC midnights), the coupon figures (percent columns are whole numbers). Exchange rates: rate direction (base units per unit in both `currencies` and `currency_rates`), carried days, a line of fewer than two points drawn empty. Marketplaces: view, tones, orders today.
- Renderers: texts written as text, empty answers drawn by the frame, a zero week still draws 1 px bars.

## What was left?
- Best sellers add a market line's revenue in its own currency to the base (widget 3's query): issue #17116.
- The Recovered carts card compares today so far with the whole of yesterday (it calls the windows without `$now`): issue #17117.

Related: docs/memory/ui/dashboard-v2-shop-cards.md, docs/memory/commerce/order-currency-screens.md, docs/memory/ui/dashboard-operations-desk-hunt.md
