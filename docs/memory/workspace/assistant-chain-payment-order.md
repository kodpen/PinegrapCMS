---
name: assistant-chain-payment-order
description: An assistant's payment card on the invoice of an order (counter sale, Collect later, split, paid by card, cancelled): when it is refused, what stops a double, who reads the order's number
module: order_payment_received
---

## When is the payment of an order's invoice refused?
- Only while the order's screen offers "Payment Received"; the refusal names the order and that button. The screen and the card ask one function, `pg_order_payment_received_offered()` (`includes/fn/order_payment_received.php`), loaded by `view_order.php` and the card alone. For such an order the assistant has the order's own action `paid`, for the whole and, with an amount, for a part (`assistant-chain-order-part-paid.md`); the refusal names both.
- Every other order's invoice follows the receipt's screen, `erp_receipt_invoice_refusal()`. Before (#22207) every invoice of an order was refused, and a counter sale has no such button.

## Which orders does that let through?
- A counter sale with "Collect later", and the open rest of a split one: `orders.type` `local`, no payment method, so it never waits on its own screen.
- A cancelled or a returned order whose invoice is still open: the open amount is net of the returns, and a closed or cancelled invoice refuses.
- An order paid by card or marked paid whose invoice is open: `paid_at` closes no invoice, the receipt does (`includes/erp/notify.php`). The card writes the one receipt that is missing. Where the site writes it by itself (`erp_auto_receipt_for_order()`), the invoice is closed and refuses, and that function writes none after a receipt that stands (`erp_order_payment_has_receipt()`).
- An invoice holds one order (`erp_invoices.order_id`); there is none of several.

## What if the order is paid between the card and the press?
- The card keeps the order's `paid_at` (`seen.paid_at` on `amount`). When it changed, nothing is recorded: the money may be the same. The open amount alone would not tell, as `paid_at` leaves it. An order that came to wait meanwhile is refused too.

## Who reads the order's number?
- The asker with the right to orders, in the answer of the tool, beside the invoice's tag; a team channel reads it with them, as a record the asker names keeps the asker's right (assistant-answer-readers.md). Where a guest reads the place (`ws_erp_payment_order_told()`) and without that right, the reason is given without the order.
- What a flow, an application or the press is told is kept for other readers and never names the order.

## When is the till asked for?
- After the refusal: the assistant proposes with what was said, and the site answers what to ask or why not. Its instructions told it to ask for the till first.
- With "invoice X is paid" it still read the invoice, then the tills, and asked (#22300): it proposed nothing, so the refusal never came. So every read of an invoice says it, `read_module` and `read_record`, and a talk that named one (#22498): `assistant-invoice-read-order-waits.md`.

Related: docs/memory/workspace/assistant-chain-payment.md, docs/memory/erp/erp-invoice-settlement.md
