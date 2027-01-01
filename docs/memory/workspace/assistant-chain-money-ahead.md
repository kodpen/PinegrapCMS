---
name: assistant-chain-money-ahead
description: The question "Apply the steps that give money back?" before a chain of changes: which sum it names for a step that cancels an order, who sends it, steps that move the same money
module: ecommerce, order_view, order_cancel_parts, payment_provider
---

## What does the question name for a step that cancels an order?
- What the cancellation itself will do, asked beforehand: `ws_order_money_ahead()` in `includes/workspace/change_order_money_ahead.php`. The sum is `pg_order_cancel_refund_owed()`'s, less what a till paid back (`pg_credit_refund_cancel_owed()`), in the order's currency: the one the card names once the step is applied (`change-order-cancel-money.md`).
- Who sends it is `pg_order_cancel_settle()`'s answer, asked as `ws_change_write_order()` cancels. `void`: "Back the way it was paid, where the payment service can send it." `manual`: the cancel box's sentence, "The payment will NOT be refunded automatically. …", by transfer, over the counter or on the provider's own screen.
- The gift card and store credit part is a sentence of its own with its sum (`pg_order_cancel_parts_lines()`, the wording from before the cancel).
- No line, and no question where no other step gives money back: nothing came in, all of it went back before, the order is cancelled already, or its money pays another invoice (the step is refused then).
- While a refund attempt has no clear answer, that attempt's sentence stands in place of a sum.

- Tried on a sandbox: for seven kinds of order, USD and EUR, the sum before the cancel and the one on the card after it were the same (confirmed 1, 2026-12-31).

## Which symptom did it fix?
- An unpaid bank transfer of $121.00 was asked about as "$121.00 – Back the way it was paid, where the payment service can send it."; so was a transfer with $50.00 in, and a counter sale to be paid later. The window took `total - refunded_amount` (#23992).

## What if two steps are about the same money?
- Cancel, then "Refund as store credit": the credit step names the sum, and the cancel only what it would say were the credit left out.
- Refund a part, then cancel: the cancel names what is left after the part.
- Each entry of `money` holds `with` and `instead` (a step's position, 0 for none): the question shows it only while that step is ticked, or not ticked (`askMoney()` in `pg_assistant_chain.js`).

## What says nothing though money was paid?
- A counter sale paid in full: its cancellation flags no refund (`commerce/order-cancel-deposit-owed.md`), so neither the question nor the card names one.

Tests: `tests/workspace_change_order_money_ahead_test.php`, `tests/assistant_chain_card_test.php`.

Related: docs/memory/workspace/assistant-chain-card.md, docs/memory/workspace/assistant-chain-order-money.md, docs/memory/workspace/change-order-cancel-money.md
