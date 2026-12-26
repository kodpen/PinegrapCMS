---
name: stock-put-back-note
description: The sentence that units of an order went back to a stock location that is turned off or gone, with the transfer link: where it is read from, every screen and answer that gives it
module: stock_put_back_note
---

## Who hears that units went back to a location that sells nothing? (#19439)
- Architect (2026-12-24): the units go back to the order's own location, on or off, as the goods most likely still stand there; the person who cancels is told, and a cancel nobody sits in front of leaves the same sentence on the order and in its answer. Not chosen: sending them to the default location, as the books would then say they are where they are not.
- Before, the cancel said nothing: the product read as in stock while the cart took it off.

## What does it say, and from where is it read?
- "3 units went back to Branch, a stock location that is turned off, so they are not for sale there: Mug × 2, Cup × 1." and "Transfer its units" (`view_stock_moves.php?location_id=<id>&transfer=1`). Five products are named, the rest counted. One sentence a location, also for many orders.
- A location closed to sale has its own sentence (`location_closed`: not for sale and not counted in the stock), also when it is turned off too.
- `pg_stock_put_back_notes($order_ids)` (`includes/fn/stock_put_back_note.php`) reads the stock history: moves with reason `cancel` whose `ref` is the order number, less what a Restore took again (reason `panel`). Nothing is stored, so no column was added.
- It goes away by itself: once the location is on and open again, or holds no unit of the product any more. A location turned off after the cancel is told too.
- An order whose own location no longer exists (no screen deletes one): the units go to the default location, and the sentence says why (`location_gone`).

## Where is it said?
- View Order: a notice "Stock put back" over the order, with the marketplace's notes. It is what the cancel box's user reads after the cancel. A refund in full that opens the return invoice says it on that screen.
- Orders list: a warning after the row's Cancel (`cancel_order.php`) and after Cancel Selected (`edit_orders.php`, one for all the orders).
- After a deletion, on the orders list, the same warning (`order-delete.md`).
- Workspace: the decision an applied change posts, and the order's drawer (`notices` of `ws_quick_edit_fields()`).
- API and MCP: `stock_put_back_notes` on `GET /orders/{id}` and in the answer of `POST /orders/{id}` (reason, location, units, products, text); an empty list when there is nothing to say.
- Site log: "Order #N: …" for every cancel (`pg_order_stock_put_back()`) and for a line cancelled on a marketplace (`mp_order_line_drop()`): the marketplace's, the job's and the customer's cancel have nobody of the shop in front of them. The customer is not told.

## Which ways put no stock back at the order's location?
- A customer's return goes where its screen says, or nowhere (`order-returns-goods-into-stock.md`). ERP returns and cancelled invoices write to the default location, which is always on.

Tests: `tests/stock_put_back_note_test.php`.

Related: docs/memory/commerce/order-cancel-stock.md, docs/memory/commerce/stock-locations-switch-off.md
