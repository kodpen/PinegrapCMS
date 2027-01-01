---
name: order-returns-unsent-units
description: How many units of a refunded return had never left the shop (order_return_items.unsent_quantity): when it is written, who reads it, their stock, the switch, undo and the API
module: return_refund_unsent
---

## Why does a return keep how many of its units had never left the shop?
- A return may name goods that were never sent. After "Mark as shipped" the figures alone (6 ordered, 5 sent, 1 returned) cannot tell "one never left" from "one of the five came back and one is still to go"; the order then asked for the returned unit again (#23110).
- The refund of the return writes the figure into `order_return_items.unsent_quantity` (step 11.0.460, PR #23597). NULL is a return refunded before the update, or a line of an old order nobody knows of: read as before, the sent units first.

## How is it counted, and when?
- `pg_return_unsent_count()` (`includes/fn/return_refund_unsent.php`) under the refund's locks, before the return is marked refunded; `pg_return_unsent_keep()` writes it after. The rule is the pure `pg_return_unsent_units()`: units with the buyer (sent, less what other returns brought back) are the first a return names, only the rest never left.
- Where staff said that the units never left the shop, as many as still wait count so, sent ones with the buyer or not (`order-returns-never-left.md`); that answer stands in the same column before the refund.
- Another return counts before it once refunded or received, and also while its goods are still to come when those of the refunded one are not wanted back (`pg_return_unsent_names_sent()`, #23891). Before, the given up unit refunded first was taken for the sent one: the order asked for it again, and one unit never came back into stock.
- A refund that did not go out clears it, but for what staff said before (`pg_return_unsent_clear()`), and it is counted again with the next one. A return whose money a cancelled exchange order freed keeps none.

## Who reads it?
- `pg_units_to_send()` as `unsent` and `apart` (`units-to-send.md`): View Order, the pick wave, the packing slip, Pack, "Mark as shipped". Its SQL twins: "To ship" and the Shipping pill (`order_list.php`), the proofs (`order_proofs.php`), the Shipping Report.
- A return with money that kept the figure names other units than a refund by lines; one recorded with 0 names the unit already refunded by lines.
- The goods lost: a unit that never left is neither unfit nor "refunded without the goods", on Returns and in Profit and loss. The average cost of a product a supplier feed counts takes it off once.

## Where does their stock go?
- The refund puts them back into stock, by the switch "Put back into stock" on the return's refund form (on; not drawn when there is nothing to put back). It follows `order-refund-stock.md`: only what the sale took and the rest of the line does not wait for.
- Only units nobody says anything of afterwards: a line that wholly never left, or any line refunded without its goods. A received line of which some had been sent is asked whole by "Goods in Stock", as before. A line said before the refund is in the stock by that.
- "Goods in Stock" does not ask a line that wholly never left (state `unsent`).
- With the switch off they stay taken, and a later cancel gives them back.
- The write runs after the refund's locks are free: a cancel takes its own lock first and the refund's inside it.

## What of the API and MCP?
- `put_stock_back` of a return's `refund` action, default true; the answer and a dry run give `stock_put_back`.

Tests: `return_refund_unsent_test.php`, `returns_without_goods_test.php`, `units_to_send_test.php`, `order_list_quick_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-refund-stock.md, docs/memory/commerce/order-returns-goods-into-stock.md
