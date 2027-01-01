---
name: order-view-erp-paid-back
description: View Order's Payment card names what the order's ERP card paid back ("Refund of the money"), which moves no refunded_amount; when it stays silent, and who reads it
module: order_erp_paid_back
---

## How does View Order say that money went back from the ERP card?
- One sentence under the payment on the Payment card, in the order's currency: "$39.95 of this order's money was already paid back to the customer from the ERP."
- "Refund of the money" on the ERP card writes nothing on the order. Before, View Order read "Paid" and named the sum only once the order was cancelled.
- Architect (2026-12-31, channel message 14226): View Order alone. Nothing is written on the order; the payment pill, Total Refunded, the Orders list, the API, the reports and the printed order stay as they are.

## Which sum is it?
- `pg_order_erp_paid_back()` (`includes/fn/order_erp_paid_back.php`, loaded by View Order alone): `erp_order_paid_back()`, which counts the payments out recorded for this order. Of an invoice of several orders: this order's own.
- `erp_order_paid_back()` answers in the currency the money moved in ($43.95 from a dollar till for a EUR order). In another currency than the order's, the sum is read by `erp_store_credit_receipts()`, at the rate of its day: €39.95.
- Less what the order counts as refunded itself (`pg_credit_refund_sent_part()`): a refund through the service takes an automatic receipt back by a payment out too, and "Total Refunded" names it already. The limit is that function's: a till payment for another part reads as the record of that refund (`order-cancel-erp-paid-back.md`).

## When is nothing said?
- Nothing paid back, or no invoice. An order without a payment out loads nothing of the ERP.
- The Refund Pending banner names the sum itself, or the refund reads "Refunded": one sum is not said twice.
- The ERP switched off: what it recorded stays paid back, so it is said.

## Who reads the sum?
- Everybody with the orders right. Architect (2027-01-01, channel message 14357): it is the order's own money and is shown with the order; who does not know it pays twice. The Refund Pending banner, the cancel box and the restore question name it by the same rule.
- Only the sum and that it was paid back. The till, the account, the document's number and a link to the ERP need the ERP right.

Tests: `tests/order_erp_paid_back_test.php`.

Related: docs/memory/commerce/order-cancel-erp-paid-back.md, docs/memory/commerce/refund-credit-after-till.md, docs/memory/erp/erp-restored-order.md
