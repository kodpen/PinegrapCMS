---
name: erp-order-reverse-hunt
description: Bug hunt of a cancelled or refunded order's way into Accounting (order_refund.php, the reverse steps of order_flow.php): what was fixed, what read clean, what was left
---

## Which area was hunted?
- The order screen's documents card's two reverse steps (Return or cancellation, Refund of the money), the card's invoice cancel, re-invoicing after a cancel, the refund by lines (`includes/erp/order_refund.php`) and the money owed per order (`erp_order_flow_money()`).

## What did PR #17066 fix?
- The Refund of the money step offered "Record the refund" to an ERP clerk without the cash right; the payment form then refused. Now the step is `blocked` with the amount owed and the reason (`erp_order_flow_refund_refusal()`), like the cancel step's (`erp-order-card-invoice-cancel-rules.md`).
- With nothing tied to the order, the account's credit stood in for the money owed in full: a cancelled 100.00 counter sale on a walk-in account holding 5,000.00 of other sales' credit proposed paying out 5,000.00. The guess now stops at the invoice's `grand_total_base` (`erp_order_flow_guessed_owed()`).
- The card's invoice cancel took the invoice's allocations off without the audit line the invoice screen writes for each ("erp allocation was removed from invoice (…)"); it writes it now.
- An invoiced order's refund by lines noted no lines, so before its return invoice was saved the same line could be refunded again from another tab (#17070): now noted under the invoice, counted as the larger of notes and returns, and carried to the order line or the new invoice once that invoice is cancelled (erp-order-refund-lines-noted.md).
- Tests: `tests/erp_order_flow_test.php`, `tests/erp_order_refund_test.php`.

## What read clean?
- The reverse step's choice: cancelled invoice done, returned in full (a 0.00 invoice needs a return), cancel only for a cancelled order with no return, outside the lock (judged by the invoice's issue date) and when the provider lets it go, else the return form with what is left; a refund not covered by returns asks for a return in the invoice's currency.
- The cancel run: offered-step check, cash right re-checked, provider first, receipts spent wholly on the invoice tied to the order, `erp_invoice_cancel()` re-reading under `FOR UPDATE`, reversing in the invoice's currency and rate, freeing the order and firing `erp.invoice.cancelled`.
- Money per order: settlements less gift card, order-tied receipts not allocated to the invoice, cancelled receipts left out, payments back from the card, base amounts on both sides; after a cancel and re-invoice the receipt is counted once.
- The read-only accountant: `erp_order_flow.php` refuses the post (`validate_erp_access()`), the card drops actions, gotos and `add_` links.
- Refund by lines: amount from `erp_return_build()`, noted `lines:` summed per line, `points-lines:` not read as `lines:`, line ids aligned with `erp_order_charged_items()`.

## What was left?
- The card's cancel frees allocations one by one before `erp_invoice_cancel()`; only a database failure or a return written in the same instant leaves them freed with the invoice standing.
