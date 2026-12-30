---
name: counter-sale-take-back
description: "Take the hand-over back" on View Order - a counter pre-order recorded as handed over by mistake waits for the buyer again; what limits it and when it is refused
module: counter_handover
---

## What does "Take the hand-over back" do?
- It stands on a counter sale's pre-order line in View Order once a unit was handed over (`hand_over_goods.php?take_back=1`, the same rights as the hand-over). `shipped_quantity` goes down; `stock_taken` and the stock on sale stay, so the units are set aside for the same order again and "Hand over the goods" offers them.
- The order's log and the audit list say both the hand-over and the take-back.
- Before, a figure typed by mistake stayed: a counter sale has no other screen that writes it.

## How many units can go back?
- `pg_counter_take_back_most()`: each unit must become one that is to be handed over. A unit a return holds (open or paid) stays handed over. Once units were refunded by lines after the hand-over, none goes back: a refunded unit waits for nobody. With none left the button is not drawn.
- It runs under the order's return and refund locks, and a form opened before another hand-over changes nothing (its hidden `was`).

## When is it refused?
- With a sentence, once an electronic delivery note went out: `orders.parasut_shipment_id` (a try without an answer too), or an ERP delivery note with `edoc_external_id` that is not cancelled. It says the goods left and nothing here calls it back.
- A paper delivery note does not stop it: it may be issued before the hand-over, and the shop can cancel it.
- The hand-over writes only the figure, the log and the audit row, and sends no webhook or message. A review request that already went out is not called back.

## Which line is it?
- A line handed over whole no longer matches `pg_counter_line_waits_sql()`; `pg_counter_handed_lines()` reads the lines with a unit handed over.

Tests: `tests/counter_handover_test.php`.

Related: docs/memory/commerce/counter-sale-preorder.md
