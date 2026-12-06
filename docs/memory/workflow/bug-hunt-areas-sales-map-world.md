---
name: bug-hunt-areas-sales-map-world
description: Bug hunt of the Sales map card's world map and the country links to the orders list (2026-12-05, #13455): four faults fixed, what read clean
---

## What did the hunt read?
- The dashboard v2 Sales map card (`includes/dashboard/v2/cards/salesmap.php`), its data (`includes/sales_map.php`), the exact country filter of the orders list (`includes/fn/order_list.php`, `view_orders.php`) and the card's renderer (`assets/js/pg_dash_cards_shop.js`).

## What did it fix (#13455)?
- An order saved with no country, whose state is a province of a country with a region map, counts for that country on the card; the country's link now lists it too (`pg_order_country_empty_states()`, `pg_order_billing_country_exact_where()`), matched by its state, never every order without a country.
- A country the store's countries table lacks was collected under its code and its row and tip read "DE"; they now name the country from the code (`pg_geo_country_label('', $code)`).
- `EL` (Greece in EU VAT and customs data) resolves to GR, as `UK` already resolved to GB (`pg_sales_map_country_aliases()`).
- A two-letter value of no country (`EU`, a typo) keeps its row and link but is not ranked or placed on the world map: it took the darkest step and alone drew an empty map.

## What read clean?
- Escaping: every name, tip and label is written with `textContent` / `setAttribute`.
- Totals: the same rule as the orders list link (`complete` or `exported`, every type, base-currency minor units through `pg_order_base_sql()`, rounded once in `pg_dashboard_v2_money()`); the link's dates cover the card's 30 days from midnight to today's end.
- Rights: the card needs the `shop_reports` gate, its links the `shop` gate, which matches `validate_ecommerce_access()` on the orders list.
- An empty store and a store with no sale in 30 days show "There are no sales in this period."; lower-case codes and `UK` resolve.

## What was left?
- A TR store does not show sales from other countries on its region map or rows; decided as unchanged in SW1 (#13133).

Related: docs/memory/ui/dashboard-v2-salesmap-world.md, docs/memory/commerce/orders-list-exact-country.md
