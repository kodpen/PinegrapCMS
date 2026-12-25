---
name: supplier-ships-direct-hunt
description: Bug hunt (#20731) of a shop whose suppliers send straight to the buyer: supplier stock in the stock value, cost of units refunded before sending, what read clean, what is missing
---

## What was walked?
- One order with a table from supplier A, a parasol from supplier B and a cushion from the shop's own shelf: the nightly files, a purchase order to each supplier, the supplier's bill, a line refunded before sending, a change of supplier. The orders were written as rows, not through the checkout.

## Whose stock is a product that a supplier feed follows?
- The supplier's: a feed that is on or paused, with the item in use (`active`), writes `products.inventory_quantity`. `erp_stock_supplier_held()` (`includes/erp/stock.php`) answers it.
- Its average cost runs over what was bought less returned, not over the count. Before, bills of 330 and 400 with 40 at the supplier gave 331.67; now 365.
- Accounting › Stock and cost values it at 0 and writes "At the supplier" under the count. Before, the shop's stock was worth goods it never owned.
- An average stored before the fix is not rewritten; the next purchase works it out.

## What does a unit refunded before sending cost?
- Nothing. The order profit pass writes a negative row `unsent:<order_item_id>` beside the line's kept cost (`erp_order_profit_with_unsent()`), from `pg_orders_units_to_send()`, the one reader of what has left.
- Profitability and the product's Performance card leave the line out (`erp_profitability_orders_sold_lines()`). Before, a parasol the supplier never sent took its cost off the order's, product's and month's profit.
- A line given back whole without a known cost no longer makes the order incomplete. A unit that was sent and came back keeps its cost.

## What read clean?
- The purchase order's paper and mail: no selling price, no margin, no buyer unless staff types the address in the notes.
- The buyer's order page and the orders API: no buy price, feed or supplier account (read in the code).
- A change of supplier in mid-month: orders already costed keep their cost.
- Units to send of a line refunded before sending, once shipping is recorded with "Mark as shipped".

## What was left?
- #20746: an order costed from the file's price never takes the supplier's higher bill (needs a decision).
- #20747: a tracking number typed alone turns a line refunded before sending into a sent one.
- #20748: Profit and loss keeps the cost of such units on an order without an invoice.
- #20749: Stock planning counts the supplier's stock as the shop's own dead stock.
- Not tried: a real carrier, a real feed over the network, the freight line and the supplier's statement on a sandbox (freight is a cost of its month by decision).

## What is missing for a shop like this?
- No line says "the supplier sends it": the pick list, packing slip and stock count ask for these units like the shop's own. An order opens no purchase order by itself; the buyer's address reaches one only through the notes, and a product never bought gets no price from the feed. The shipment mail does not say what is in that parcel and what is still to come. A return is received by the shop; one sent on to the supplier is a purchase return made by hand, with no link to the buyer's.
