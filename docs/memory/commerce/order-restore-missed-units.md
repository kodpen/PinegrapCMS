---
name: order-restore-missed-units
description: Units a cancel put back and Restore Order could not take again stay in stock_returned, so a return puts them into the stock no second time; who reads the column on a live order, and the known limit
module: order_restore_stock, returns_stock, stock_waiting
---

## What happens to the units a restore could not take again?
- They stay in `stock_returned` of the line or the set's part: the restore lowers it only by the units it took (`pg_stock_returned_taken_sql()`, PR #24320). So a live order can have it above 0.
- Before, the restore cleared it. A counter sale of 2 came back, was cancelled with "Put the sent units back", the 2 were sold on and the order restored: its return then put the same 2 into the stock again (#24295).

## What does a return of such an order do?
- It refuses units the line does not hold (`pg_return_stock_cancelled()`, in SQL `pg_return_stock_cancelled_sql()` for the report of returned goods). Of 2 units 1 could be taken again: a return of 1 goes into stock, the next one of 1 is refused.
- Units another return of the line settled are taken off first (`pg_return_stock_settled()` without the return itself); `stock_taken` still counts them.
- A return that names more than may come in is refused as a whole line, a set too when one part is short. The sentence names the units that did not go back ("Only these did not: 1 × Lamp") and sends the person to the product's own screen to add them by hand.

## What do a second cancel and a second restore do?
- The cancel puts back what the line holds and adds it to the record, so the sum is never more than was sold. The restore asks again for all that is in the record.
- Goods that come in for the restored order (`pg_stock_waiting_take()`) lower the record too: they make up for the missed units.

## Who may not read stock_returned on a live order as "refunded"?
- "Taken from stock: a of b" and the wait of a pre-order count refunded units by the refunds (`pg_units_to_send()`, `pg_order_line_has_rest_sql()`). With the column they would say that nothing is missing.
- Read on a cancelled order alone: the row "Stock put back" and Paraşüt (`parasut_order_took_stock()`).

## What is the known limit?
- A line sold past the stock and sent all the same, cancelled with its sent units put back and restored while the stock had none: its goods do come back, and the return refuses them. Nothing on the line tells this from goods that were put back and sold on.
- Accepted (architect, 2026-12-31): units too many that nobody sees are worse than a refusal that is seen, and the sentence says that the stock is corrected by hand. If it is met often, it needs a field of its own, and the owner is asked.

Tests: `tests/order_restore_missed_units_test.php`.

Related: docs/memory/commerce/order-cancel-stock.md, docs/memory/commerce/order-returns-goods-into-stock.md, docs/memory/commerce/order-restore-says-missing.md
