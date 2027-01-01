---
name: order-returns-goods-into-stock
description: Goods received of a return: per line the units fit for sale and the stock location that takes them, the unfit ones to a location closed to sale, what is moved once and put right later
module: returns_stock, returns_stock_form
---

## Where do the units of a received return go?
- Owner (2026-12-24, poll 454): goods that come back go into stock, the ones not fit for sale to a location closed to sale. Nothing is said by default, then `order_return_items.fit_quantity` stays NULL and no stock moves.
- "Mark the Goods Received" on the return's screen asks per line: how many are fit and into which location open to sale; the others go to a location closed to sale or nowhere, with a reason (left empty: the return's reason).
- Said later or put right: the card "Goods in Stock" (`pg_return_stock_save()`), while the return is received, refunded or closed. Only the difference moves.
- A counter sale's form asks the short way: one place for all, a box a line where some are not fit; checked before the return is written.

- The units not fit are a loss in Profit and loss, in the month the goods were received (`erp/erp-profit-goods-lost.md`).

## Where is it kept?
- `pg_stock_change()` alone, reason `return`, ref `return:<return>:<line>` or `return_unfit:<return>:<line>`. Where the units stand is read back from there; nowhere = said, and no unfit move. `stock_moves.ref` has no index: ask with `product_id`.
- A set's part can also be "Kept by the buyer": those units go nowhere, and each part has a row ([[order-returns-set-parts]]).
- `fit_quantity` of a set counts complete sets fit; the pieces of each part are in its row, and where they stand in the moves.
- The reason is written beside the units that are not fit ("Lamp: 1 not for sale at Damaged goods (Glass cracked); Mug: 1 for sale at Main warehouse"), on the card and in the audit trail (`pg_return_stock_line_text()`). Before, it ended the line and stood beside a set's part that was fit (bug #20978).
- The reason of units that went nowhere stands in the audit trail and the site log alone.

## What of a site without stock locations?
- The figure is added to the total. A plain line can be put right, and a set whose parts have rows. A set said before the rows cannot, as nothing says how many of each part came in: the screen says so (state `final`).

## Who is not asked?
- A product that is not tracked, deleted or in the Recycle Bin. A set whose contents the order does not hold says so in one sentence.
- A line whose cancel put these units back (`pg_return_stock_cancelled()`: `stock_returned` above 0 and fewer still out than the return names, less what other returns of the line settled), a restored order's too (`order-restore-missed-units.md`); the sent units of an order cancelled in part are asked (#21063). A line whose units never left the shop: the refund settled them (`order-returns-unsent-units.md`).

## Why are units never put back twice?
- The status and the stock are written in one transaction under the order's return lock, then its cancel lock (`pg_return_stock_lock()`; never the other way round).
- `pg_return_stock_settled()`: units of a line whose return said where they went, or was refunded without its goods but for those that never left. The order's cancel, its deletion and a marketplace's cancelled line leave them out.
- Goods given back to the customer leave the stock again, as many as are still there.
- A correction whose units were sold meanwhile is refused and changes nothing. `return` may lower a location closed to sale for this (`pg_stock_reason_lowers_closed()`).

## What follows a move?
- `pg_return_stock_announce()`: waiting orders take their units, then each product whose total changed is announced once, source `return`. Units at a closed location change no total; from one open location to another: [[stock-random-steps-hunt]].

API and assistant: `api/api-returns-goods.md`. Tests: `tests/returns_stock_test.php`.

Related: docs/memory/commerce/order-returns.md, docs/memory/commerce/counter-sale-returns.md, docs/memory/commerce/stock-locations-closed.md
