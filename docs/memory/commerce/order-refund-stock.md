---
name: order-refund-stock
description: "Put back into stock" of a refund by lines: which refunded units go back on sale, the one count behind the box, the dry run and the write, a later cancel and restore, the API parameter
module: order_refund_stock
---

## Which units does a refund by lines put back? (#23075)
- The refunded units that have not left the shop, as far as the sale took them, a set's parts too; never one the rest of the line still waits to be sent with. Four ordered, two taken, two refunded: the two taken stay for the two still owed. Before, they stayed taken until a cancel and no screen said so.
- Units that were sent are a return's matter; a return's own units that never left: `order-returns-unsent-units.md`. An amount names no line and puts nothing back. A counter sale's goods count as handed over, so a part refund gives none, but for a pre-order's units not handed over yet.
- Decision: `workflow/decisions-made-product-462.md`. Refunds from before this are not swept: their units stay taken until the order is cancelled.

## How is it counted?
- `includes/fn/order_refund_stock.php`: `pg_order_refund_stock_rows()` compares the line in `pg_units_to_send()` with and without the refund (the `$more` argument of `pg_orders_units_to_send()`), then `pg_stock_put_back_parts()` as the cancel does. The box and a dry run ask before the refund is noted, the write after it (`$noted`).
- The write is `pg_order_refund_stock_back()`, from `pg_order_refund_book()`, so an unclear refund settled later does it too (the attempt's details keep `put_stock_back`). It runs under the order's cancel lock; a cancel at the same moment gives everything back itself.
- It lowers `stock_taken` and raises `stock_returned` (`order-stock-taken.md`), so nothing goes back twice. Waiting orders take the units first (`$serves` of `pg_stock_put_back_units()`), and the log gets the cancel's line.
- A refund that cancels the order (`pg_order_refund_cancels()`, [[order-refund-cancels]]): the cancel puts the stock back, with the same choice.

## What does the box show?
- The switch "Put back into stock", on, only while the chosen lines hold such units (`erp_refund_preview`, `data.stock`: units and the sentence for on and off). Not drawn, `put_stock_back_shown` is not posted and the default holds.
- The API and MCP: `put_stock_back` of `POST /orders/{id}/refund`, method `service` with `lines`; `service_refund.stock_put_back` answers the count, in a dry run what would go back. With an amount it is refused (422).
- A Workspace change's refund by lines asks nobody: the default.

## What happens to them afterwards?
- A later cancel puts back only the rest. A restore takes again only what the order still needs (`pg_stock_take_again_units()`): refunded units stay on sale and in `stock_returned`. The Restore Order confirm names that number, the row "Stock put back" the whole sum.
- A pre-order's wait leaves refunded units out of what is asked, by the refunds and not by `stock_returned`.

## What does "Taken from stock: a of b" ask for after a refund? (#23994)
- The units the order still needs: a line's quantity less those refunded before they were sent, put back or never here. Three pre-ordered, one refunded before any came in, two came in: no note, where it read "2 of 3". A part of a set in "Contents" the same, by its units in one set.
- `pg_order_view_stock_taken_fact()` takes off `refunded` of `pg_orders_units_to_send()` alone: the row's `stock_returned` also holds units a restore could not take again (`order-restore-missed-units.md`). View Order reads the units once for the whole order, one without an address too.

Tests: `tests/order_refund_stock_test.php`. Related: docs/memory/commerce/order-cancel-stock.md, docs/memory/commerce/order-refund-by-lines-gives-back.md
