---
name: orders-without-ship-date
description: All Orders' Date Type "Order Date (without a ship date)" and the Shipping Report's "No date" heading that opens it: the same orders, how Shipping Status reads with it, the link's period
module: order_list, order_page_list, store_lookups
---

## How are the orders without a ship date listed?
- Advanced Filters, Date Range, Date Type "Order Date (without a ship date)" (`date_type=no_ship_date`): the orders with goods for an address that has no ship date. The period is the order date's, as there is no ship date to go by.
- `pg_order_list_no_ship_date_sql()` (`includes/fn/order_list.php`) sits in the list's period condition, so the figures, the exports and each batch follow it.

## How does Shipping Status read with it?
- Of the undated address's goods alone, unit by unit as the report counts (`shipping-report.md`): Unshipped has a unit left to send (none refunded before sending), Shipped a unit sent, any other status one of the two, so a partly sent order is under both. An order whose dated address waits and whose undated one is sent is not Unshipped here.

## What does the report's "No date" heading open?
- The orders its column counts, with the report's own status (Any, Unshipped, Shipped), from the first to the last order date among them (`pg_shipping_report_no_date_bounds()`). The column counts units, the list orders.

Test: `tests/orders_without_ship_date_test.php` runs the filter and the report's count on SQLite over the same orders.

Related: docs/memory/commerce/shipping-report-no-date.md, docs/memory/commerce/delivered-date-orders-filter.md
