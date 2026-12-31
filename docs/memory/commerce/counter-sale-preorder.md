---
name: counter-sale-preorder
description: A pre-order sold at the counter waits for its hand-over; stock that comes in is kept for it first, staff press Hand over the goods on View Order
module: counter_handover
---

## May a pre-order be sold at the counter?
- Yes (#23006, PR #23557), by the till and `POST /orders`. Owner (2026-12-28): it is sold and waits for its hand-over (`workflow/decisions-made-product-461.md`).
- Before, the line counted as handed over at the sale: goods that came in went on sale and nobody was told.

## Which counter line waits?
- One with a pre-order day whose `show_shipped_quantity` is 1 and `shipped_quantity` is below its quantity: `pg_counter_line_waits_sql()` / `pg_counter_line_wait()` (`includes/fn/counter_handover.php`), read by every other place.
- The mark is written at the sale, for goods only (no access, ticket, service). Lines sold before that have none and stay handed over.
- A pre-order sold past the pieces in the shop (1 there, 2 sold) waits for the rest: the units its sale took count as handed over. Architect (2026-12-31), resting on part 461: a unit that is not on the shelf, of a product whose day is ahead, is sold on pre-order too. Before, the line got no day and nobody was told that a unit was owed (#23995).
- That is asked after the stock is taken, of what the line itself took (`stock_taken`), never of the stock again: `pg_counter_line_wait_short()`. Of a set, one counts as handed over when every tracked part of it was taken.
- A counter line on plain back order, with no pre-order day, stays handed over.

## What happens when the goods come in?
- They are set aside for the waiting orders, oldest first (`arrived-goods-waiting-orders.md`): `stock_taken` rises, the stock on sale does not. The notice and the log name the counter's orders too.
- View Order says how many can be handed over and how many are still on pre-order. "Hand over the goods" (`hand_over_goods.php`) writes `shipped_quantity`, in parts too, never more than was set aside. A form opened before another hand-over changes nothing (its hidden `was`). It waits for a return or a refund being saved for the order, as the take-back does (`pg_counter_locked()`).
- One recorded by mistake is taken back: `counter-sale-take-back.md`.
- A line whose proof the buyer has not approved is not handed over: the approval or a refund frees it (`order-line-proofs-delivery-note.md`).

## What if the buyer does not want a unit that waits?
- Refund on View Order, by lines, with the ERP on: `counter-sale-refund-by-lines.md` (#23899). The unit waits no more, and goods that come in are not kept for it.

## What do the other screens say?
- The receipt shows the pre-order while a unit waits. A return takes what was handed over ("1 of 3 sent"); a cancelled sale gives back what was set aside, nothing for units that never came.
- Pick list and packing slip hold no counter sale: it has no recipient. Its one delivery note waits until all of it is in the shop (`erp/erp-waybill-goods-not-in-shop.md`), and leaves off units refunded before the hand-over.
- The day of the pre-order goes from View Order and the receipt once nothing of the line is left to hand over, the rest refunded too.
- The buyer gets no message when the goods come in: the core sends none for a counter sale.

## Which sales hold goods to hand over?
- All Orders, quick filter "To hand over" (`?quick=hand_over`): a counter sale with a unit in the shop that View Order offers to hand over now. Drawn, with its count, only while an order is on it or it is on (`orders-list-quick-filters.md`).
- `pg_counter_order_ready_sql()` (`counter_handover.php`) is `pg_counter_handover_lines()` with ready above 0, in SQL: a change of one is made in both. Units taken above units handed over; a set by every component; untracked goods once the pre-order is out; not refunded, no proof open.

Tests: `tests/counter_handover_test.php`, `tests/counter_sale_preorder_test.php`.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/counter-sale-overview.md, docs/memory/commerce/units-to-send.md
