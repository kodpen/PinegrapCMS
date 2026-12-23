---
name: order-report-level-storage
description: A new "Summarize by" level of Order Reports needs a schema step (order_reports.summarize_by_1..3 are ENUMs, an unknown level is saved as ''); which stored rows tell what an offer brought
module: order_report
---

## Can Order Reports get a new "Summarize by" level without a schema change?
- Not one a saved report keeps. `order_reports.summarize_by_1`, `summarize_by_2` and `summarize_by_3` are ENUMs that list every level by name; `order_report_filters.field` lists the filter fields the same way.
- An ENUM takes a value it does not list as `''` without an error. So Save & Run asks first: `pg_report_levels_mark_refused()` reads each column's type (`pg_schema_column_type()`) and refuses a level it does not list, on the order report and the visitor report; nothing is stored. Before, the report was saved without the level.
- The refused form comes back with its levels, so the report is drawn under the error. A value that is no level of the screen is dropped.
- `offer` is such a level until the three columns list it: it runs, as a level and as the ready report "Sales by offer", and Save refuses it. The same code saves it once they do (tried with the columns widened).
- The column's type is kept in the schema cache file; the upgrade runner clears it.
- How such an ENUM is widened: the list is read with `install_column_info()` and the value is added at its end, as `upgrade_2026_4_10_visitor_retention()` did for the visitor report's `device`.

## Which rows say that an offer changed an order?
- `orders.discount_offer_id` (order discount), `order_items.offer_id` on an active line (product discount or gift), `ship_tos.offer_id` (shipping discount): what `pg_offer_usage_counts()` counts, for complete and exported orders. `orders.special_offer_code` is only the code that was typed, also when it gave nothing.

## Do the rows say how much an offer took off?
- Order discount: yes, `orders.discount`.
- Shipping: yes, `ship_tos.original_shipping_cost - shipping_cost`.
- Product discount and gift: no. `order_items.price` is overwritten with the discounted price (`apply_offers_to_cart()`) and the line keeps no price from before; `discounted_by_offer` and `added_by_offer` say only that it happened. The product's price today or the offer's action today may have changed since the order.

Related: docs/memory/commerce/order-report-screen.md, docs/memory/release/migration-step-helpers.md
