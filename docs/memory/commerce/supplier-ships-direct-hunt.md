---
name: supplier-ships-direct-hunt
description: Bug hunt (#20731) of a shop whose suppliers send straight to the buyer: supplier stock in the stock value, cost of units refunded before sending, what read clean, what is missing
module: stock_supplier_held
---

## What was walked?
- One order with a table from supplier A, a parasol from supplier B and a cushion from the shop's own shelf: the nightly files, a purchase order to each supplier, the supplier's bill, a line refunded before sending, a change of supplier. The orders were written as rows, not through the checkout.

## Whose stock is a product that a supplier feed follows?
- The supplier's: a feed that is on or paused, with the item in use (`active`), writes `products.inventory_quantity`. Architect (2026-12-25): such a count is worth nothing in the shop's stock; once no item is followed it is the shop's again. With several stock locations only the units at the default one are the supplier's (`erp/erp-stock-supplier-own-units.md`).
- `includes/fn/stock_supplier_held.php` answers it; asked by Stock and cost, the accountant's pack, the average cost, both dashboards' Stock Value, dead stock (Stock Planning, `GET /erp/stock-plan`), a stock count's difference and the goods lost of Profit and loss.
- The average runs over units bought and not yet sold by the documents (`erp_stock_unsold_units()`), or the shop's own units elsewhere when they are more, 0 for a shop that only passes orders on: the bill's own price is the cost. Before, bills of 330 and 400 with 40 at the supplier gave 331.67; now 400. A wrong stored average goes with the next purchase.
- Stock and cost says how many products have units at the supplier and opens their list (`?show=supplier`); the pack's Summary says it and lists them on the sheet "At the supplier".

## What does a unit refunded before sending cost?
- Nothing. The order profit pass writes a negative row `unsent:<order_item_id>` beside the line's kept cost (`erp_order_profit_with_unsent()`), from `pg_orders_units_to_send()`, the one reader of what has left.
- Profitability and the product's Performance card leave the line out (`erp_profitability_orders_sold_lines()`). Profit and loss does the same for an order without an invoice (#20748, `erp/erp-profit-report-rows.md`). Before, a parasol the supplier never sent took its cost off the order's, product's and month's profit.
- A line given back whole without a known cost no longer makes the order incomplete. A unit that was sent and came back keeps its cost.

## What read clean?
- The purchase order's paper and mail: no selling price, no margin, no buyer unless staff types the address in the notes.
- The buyer's order page and the orders API: no buy price, feed or supplier account (read in the code).
- A change of supplier in mid-month: orders already costed keep their cost. One costed from the file's price keeps it after a higher bill, by design (`erp/erp-order-profit-cost-came-later.md`); the card calls it an estimate.
- Units to send of a line refunded before sending, once shipping is recorded with "Mark as shipped".

## What was left?
- A shop that follows a feed and keeps pieces of the same product at the default stock location: they are worth nothing here. Kept at another location they count.
- #20747: a tracking number typed alone turns a line refunded before sending into a sent one.
- Not tried: a real carrier, a real feed over the network, the freight line and the supplier's statement on a sandbox (freight is a cost of its month by decision).

## What is missing for a shop like this?
- No line says "the supplier sends it": the pick list, packing slip and stock count ask for these units like the shop's own. An order opens no purchase order by itself; the buyer's address reaches one only through the notes, and a product never bought gets no price from the feed. The shipment mail does not say what is in that parcel and what is still to come. A return is received by the shop; one sent on to the supplier is a purchase return made by hand, with no link to the buyer's.
