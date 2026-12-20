---
name: dashboard-v2-shop-cards-hunt
description: Bug hunt of the new dashboard's shop cards (Ecommerce Summary, Sales Map, Orders, Offers, Exchange rates, Marketplaces, 2026-12-20): what was fixed, what read clean, what was left
---

## Which area was it?
- `includes/dashboard/v2/cards/` shop.php (with its Stock part), salesmap.php, orders.php, offers.php, fx.php, markets.php, their gates in cards.php and their renderers in `assets/js/pg_dash_cards_shop.js`. Not the Operations Desk (`dashboard-operations-desk-hunt.md`).
