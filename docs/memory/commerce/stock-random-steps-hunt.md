---
name: stock-random-steps-hunt
description: Bug hunt (2027-01-01, #24270) of the number of pieces after random steps through every door that moves stock: how the run is built again, what was fixed, read clean and left
module: stock_waiting, returns_stock, order_restore_stock
---

## What was run?
- On a sandbox some 7,400 steps in 83 walks of 60 to 190 with a fixed seed, in a shop with three locations and one closed to sale, and in one without locations; 13 rounds of four processes at once on one shop.
- Doors: the storefront API's cart and confirm (pressed twice, left, held, expired), counter sale, marketplace order (read twice, cancelled, a line dropped), cancel, restore, delete, refund by lines against a card service's stand-in, return (received, put right, given back, never sent), exchange, parcels, short pack, hand-over.
- And: transfer, API `set` and `adjust`, Edit Product, bulk edit, barcode, import, supplier feed, stock count, purchase order and invoice, sales invoice, make, the Workspace's write, tracking off and on, Recycle Bin.

## What was fixed? (none of it is in 2026.4.10, which has no stock locations and no waiting orders)
- Units that change their location in one save while the total does not rise: Goods in Stock of a return put right, two boxes of Edit Product, two `stock:` columns of an import. An order waiting at the location that got them went on waiting beside them; after a return a bundle kept its old stock and sold sets that could not be made. `pg_stock_moved_between()`, and `$raised` of `pg_stock_give_waiting()`.
- A restored order stands again before it takes its stock: a delivery saved at that moment gave it its units, then the restore took them again, and pieces were lost. The restore reads each line again under the product's lock (`pg_stock_waiting_lock()`).
- The stock history named nobody for a sale, cancel, count or invoice made over the API: now the application's owner, as the audit trail and a transfer (`pg_stock_moved_by()`); a shop front's buyer is never the owner.

## What read clean?
- After every step: total = its open locations; each location = start + its moves; an order holds what the history says it took; a bundle = its scarcest part; no hold of a placed order; a refused step changed nothing; a second press moved nothing.
- One figure on Edit Product, `GET /products`, `GET /inventory` and the ERP stock levels.
- Four at once: nothing below zero, no buyer's order past the stock while only buyers act. Staff who take units out between a buyer's check and the order leave that order short: it waits.

## What looks wrong in such a run and is not?
- A count sets less than was counted: pieces sold and not sent are kept.
- Lines sold while the product was not tracked wait beside stock: `arrived-goods-waiting-orders.md`, limits.
- A removed tracking number leaves the shipped quantity, so the goods stay sent.

## How is the run built again?
- A script outside the site calls the Site API (`X-Forwarded-Proto: https`; the key made after the ERP is switched on) and posts the panel's own forms; marketplace packages, the feed's file, short pack and delete run through their functions in a process that loads `init.php`.
- New products for each run, so a seed runs again without a new database. Written by hand: an order marked as paid by card, a hold's end, a location switched off.
- The check needs no forecast of who gets what: stock + units with orders changes only by what came in or left the shop in that step.

## What was left?
- A supplier feed with several locations: #24294, needs a decision. A return after a cancel and a restore without stock: #24295.
- Not tried: waves, a default location changed on the way, back-in-stock mails, a real marketplace or carrier, the stock value, the Assistant's words, MySQL 5.7 and 8.

Tests: `tests/stock_moved_between_test.php`, `tests/order_restore_arrived_test.php`, `tests/stock_locations_model_test.php`.

Related: docs/memory/commerce/arrived-goods-waiting-orders.md, docs/memory/commerce/stock-moves-hunt.md, docs/memory/commerce/stock-two-places-hunt.md
