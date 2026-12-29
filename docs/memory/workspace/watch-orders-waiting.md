---
name: watch-orders-waiting
description: read_watch's kind orders_waiting, the unpaid orders and those past their ship-by day a Site keeper's duty reads as one list, and ship_by of a single order in read_record
module: order_list, pick_waves
---

## Which orders wait?
- `read_watch {kind: orders_waiting}` (`includes/workspace/watch_orders.php`), under `orders:read`; a duty of the Site keeper names it under its `reads`. Before, a duty could only search orders by words, so it told of late or unpaid orders by chance.
- Unpaid: the orders list's quick filter "Awaiting payment" (`pg_order_list_quick_sql()`). Orders paid at the door or on the customer's account are in that filter too; here they are counted apart (`paid_at_the_door_or_on_account`), as nobody has to chase them.
- Past their ship-by day: `pg_pick_waiting_addresses()` with a `ship_by` before today (`pg_pick_ship_by_tone()`), the pick waves' rule: the address's own ship date, else the paid day plus the method's handling days. So an order older than `PG_PICK_WAITING_DAYS`, one that waits for a proof, and an advance order not out yet are not late.

## What does a row hold?
- id, number, day placed, amount in the order's currency, and `ship_by` of a late one. The ten oldest, the whole count and `not_listed` beside them. No name, address or line, so the list does not mark the job as one that knows words from outside; an order opened with `read_record` does.

## Where is the ship-by day of one order?
- `ship_by` (Y-m-d) in `read_record` of an order and in the Site API's record route, by `ws_ai_record_noted()`: the earliest of its addresses with something to send. Left out when nothing waits to be sent or its payment has not arrived. The keeper is given it too (`ws_keeper_customer_record()`).

## How does the mail tell a number beside one order?
- `ws_keeper_report_sentences()`: a number of orders, products, forms or comments is the whole, and one named beside it is among them: 14 late orders and order 9002 read "(14): Order 9002, …". Before it said 15.
- An order named in a mail has to be opened first; a number need only stand in what the run was shown.

Tests: `tests/workspace_watch_orders_test.php`.
