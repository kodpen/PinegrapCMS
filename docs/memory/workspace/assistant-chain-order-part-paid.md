---
name: assistant-chain-order-part-paid
description: A payment with an amount or a till on an order that waits for it, proposed by an assistant (order, action paid): the part, the exact rest, what is asked and refused
---

## What does `paid` do with an amount? (PR #22927)
- Smaller than what the order waits for: that part is a receipt on the order's invoice, by the function of Record a Receipt (`erp_post_receipt()`, with the order's id, through `ws_erp_payment_record()`). The order keeps waiting and reads "Partially paid"; nobody is mailed.
- Everything at once, with no till named and no receipt on the invoice yet: the whole payment, as the "Payment Received" button. It asks for no till and writes nothing in the ERP.
- Exactly the rest after an earlier receipt, or everything with a till named: one receipt by the same function (#23132). It pays the invoice, the order is marked as paid and the buyer gets the mail of a paid order. With no amount given, the amount is what is open.
- Before, the last part (€16.30 after €25.00 of €41.30) went the way of the button: order paid, invoice open for €16.30, the till short, and a till the person had named was dropped without a word.
- More than what is open: refused, with the open amount named.
- Before PR #22927 any amount but the whole was refused, on the invoice of a waiting order too (`assistant-chain-payment-order.md`).
- Decision, architect (2026-12-28): "The order's own action takes an amount, through the one function a person's part goes, one card, a person's press, more than the open amount refused."

## What is asked, and what is filled in?
- Asked: the till or bank account of every receipt, the closing one too, with the list the receipt's screen offers. Filled in and shown: day, method, description, rate, as on an invoice's payment (`assistant-chain-payment.md`).
- The part's fields are kept on the change with `part` = `receipt`, those of the closing one with `receipt_rest`. `ws_order_document_word()` turns them into the words `part_paid` and `rest_paid`, which pick the label, the sentence of the decision and the way back.

## Who may?
- The rights of the receipt beside those of the order: the ERP with write, and cash and bank. Without them the card's figures are hidden. Always a person's press.

## What is refused, by the rules of the receipt?
- No invoice yet (`no_invoice`): an `invoice` step before it in the same chain lifts it. A draft invoice: issue it first.
- A named till is never dropped: with the ERP off, no invoice, or a payment a gift card was short of, the card says why it takes no till. With the ERP off and no till named the whole is the button's, whatever was received.
- An invoice that is short of another amount than the order waits for takes no closing receipt here. A cancelled order: nothing (`order_cancelled`).
- An order on the customer's account waits for no payment: its invoice takes the receipt.
- A currency other than the order's is never converted; the person is asked for the amount in the order's. A till in another currency follows the receipt's own rule.

## What if something changed before the press?
- The card keeps the open amount and the order's paid date. When either changed (another receipt, Payment Received), nothing is recorded and the refusal names the open amount now.
- The write runs under `pg_order_cancel_lock()`, the lock Payment Received takes. Two presses at one moment wrote one receipt (confirmed 1, 2026-12-28).

## How is it taken back?
- On the receipt's own screen, "Cancel the Receipt"; after the closing one the order waits for its payment again. A part's step does not carry "Cannot be undone"; the closing one's does, as the buyer was told.

Code: `includes/workspace/change_order_part_paid.php`, called from `change_order_money.php`. Tests: `tests/workspace_change_order_part_paid_test.php`.

Related: docs/memory/workspace/assistant-chain-order-money.md, docs/memory/workspace/assistant-chain-payment.md, docs/memory/erp/erp-order-part-payment.md
