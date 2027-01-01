---
name: erp-stock-count-held-units
description: Which orders' pieces a stock count keeps beside the stock (paid and to send, waiting for their payment, without a shipping address), who reads them, and what a counter sale holds
module: stock_count_held
---

## Which pieces does a count keep?
- Pieces that left the stock at the sale and still stand on the shelf: `pg_stock_count_held()` (`includes/fn/stock_count_held.php`), over every stock location, in two kinds: `sending` (orders waiting to be sent) and `paying` (orders waiting for their payment, `pg_pick_payment_ready_sql()` not met: a bank transfer or payment slip, a card still to be charged, a part gift cards left unpaid).
- `scan_stock` is the stock plus both, at the scan and at a changed hand correction (`erp-stock-count-scan-stock.md`).
- An order paid between the scan and the apply only moves from one kind to the other. One cancelled in between gives its pieces back to the stock, and the apply takes them once.

## Does an unpaid order take stock?
- Yes, every order that reaches `complete` does, at the order: a bank transfer order is placed as `complete` with `paid_at` 0, and `pg_order_complete_line_stock()` takes its units and records `stock_taken`. Nothing more is taken at the payment.
- An order still `incomplete` (a card page left open) only has a claim in `stock_holds`; the stock figure does not know it, so its pieces are not added. A line sold while its product tracked no stock records 0 taken and holds nothing.

## How many pieces of a line?
- `pg_stock_count_held_units()`: what the sale took less what was sent, never more than is still to send. Sent and to send come from `pg_orders_units_to_send()` (`commerce/units-to-send.md`), the one reader. A half sent address keeps its other half; pieces refunded before sending are free again (confirmed 1, 2026-12-26).
- A bundle holds its components (`order_item_components`), not itself.
- An order older than `PG_PICK_WAITING_DAYS` with nothing recorded holds nothing: nobody knows whether its goods left. A pre-order and an address with a requested arrival date count from their day (`commerce/arrival-date-counts-the-days.md`).

## What of an order without a shipping address?
- The same rule: its line has a Shipped quantity box on View Order too, and until one is typed its pieces are to send. A shop that hands such orders over without typing it sees them named on the count's line.
- A counter sale (`orders.type` `local`) holds none but its pre-orders set aside and not handed over (`commerce/counter-sale-preorder.md`), also one on "Collect later": that means the money comes later, the goods were handed over at the counter.

## Who else reads them?
- The short pick, by the same read and rule (`pg_pack_held_rows()`, `commerce/pick-pack-short-count.md`), with no condition of its own: the same orders, for one location. Of the short pack's own address it counts only the pieces neither scanned nor missing.

## Why?
- Architect (2026-12-24): the count keeps the pieces of unpaid orders too. Symptom: 10 on the shelf, 3 of them for a bank transfer order, stock 7; counting 10 set the stock to 10 and the 3 were sold a second time.

Tests: `tests/stock_count_held_test.php`.

Related: docs/memory/erp/erp-stock-count-scan-stock.md, docs/memory/commerce/order-stock-taken.md
