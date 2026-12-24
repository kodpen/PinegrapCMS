---
name: order-report-by-offer
description: Order Reports' "Offer" level: an order stands under every offer that changed it, by the marks of the offer's use count; names, order, shares, the Discount column
module: order_report
---

## What does the "Offer" level count?
- The orders an offer changed, with a code, without one or by itself: `pg_order_report_offer_marks_sql()` reads the three marks of `pg_offer_usage_counts()` (`orders.discount_offer_id`, `order_items.offer_id` on an active line, `ship_tos.offer_id`), so a report of all complete and exported orders shows the number the offer's limit counts. `tests/order_report_by_offer_test.php` fails when the use count gets another mark.
- "Special Offer Code (as typed)" is the other level: the code the customer typed, also when it gave nothing.
- Before (#18977), an offer without a code could not be reported.

## Where does an order of two offers stand?
- Under both. `pg_order_report_file()` counts an order once in each group: once in its year, once under each offer below it. The Grand Total is the orders' own, so the offers' rows can add up to more, and shares to more than 100%; a line under the table says so.
- The chart's shares are of the Grand Total, as the table's (`pg_report_view_chart(..., $whole)`), not of the groups' sum.
- An order no offer changed stands under "No offer applied" (the English key "No offer" belongs to a design template with another Turkish).

## How is an offer named and sorted?
- By its code, as All Offers names it; two offers of one code add their message or number; one deleted since reads "Deleted offer (9)". Groups are kept by id until `pg_order_report_name_offers()` names them.
- "Name or date" sorts by those names in PHP, the orders without an offer last: the query reads an order once and cannot sort them.

## What does the Discount column show under an offer?
- The orders' own discount (`orders.discount`), as in every grouping. What a product discount or a gift took off is inside the line's price and is not kept (`order-report-level-storage.md`); the line under the table says it.

## Which doors list the levels?
- The report screen and its ready reports strip ("Sales by offer") only. Order Reports has no export and no scheduled sending; printing is the browser's; `GET /reports/sales` and its MCP tool group by offer too (docs/memory/api/api-sales-report-group-by.md).

Related: docs/memory/commerce/order-report-screen.md, docs/memory/commerce/order-report-level-storage.md, docs/memory/commerce/offer-use-at-submit.md
