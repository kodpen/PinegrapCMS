---
name: refund-money-used-elsewhere
description: A refund of an order's money that already pays another ERP invoice asks once more: every door, API 409 refund_money_elsewhere and confirm_money_elsewhere, what counts as elsewhere (#19908)
module: refund_money_elsewhere
---

## Can an order's money be refunded while it already pays another invoice?
- Only after a second yes. A return leaves money on its invoice, "Free … from this invoice" makes it unallocated and it can be put on a later invoice (`erp/erp-free-over-allocated.md`); the refund's own limits (paid less refunded) know nothing of that.
- Architect (2026-12-24): one rule for the panel and the API: without the confirmation nothing moves, and the invoice and the amount that stands there are named.
- ERP off: no question, no query.

## Which doors ask?
| Door | Without the yes |
|---|---|
| A return's refund: service, recorded, store credit | the return screen asks; API and MCP `POST /returns/{id}` 409 |
| View Order › Refund, by amount or by lines | the screen asks |
| Cancel on View Order, when the cancel voids the payment | the screen asks, nothing is cancelled |
| Cancel in the Orders list (row, bulk), an order's or a return's change card in the Workspace | refused, with the words where to confirm |
| Cancel over the API, when auto refund is on | 409, a dry run too |
| Mark refund as processed, recorded or as store credit; `POST /orders/{id}/refund` | the screen asks; 409 |
| Record a Payment opened from the order's "Refund of the money" step | the form asks |
| A customer's own cancel | nobody to ask: cancelled, the payment is not voided but left to the operator (`manual_required`), a log line names the invoice |
| A refund the payment service reports by itself | it happened: the line and the `payment_notice` alert name the invoice |
- A cancel that voids nothing (unpaid, auto refund off, partly refunded) asks nothing: no money moves then.
- Not a door: a payment recorded in the ERP without the order (nothing ties it to one), a marketplace's cancel and the unpaid transfer job (no void).

## How does the API say it?
- To an app connected by sign-in over MCP the refund stays closed: the money gates come before the confirmation is read.
- 409 `refund_money_elsewhere`, field `confirm_money_elsewhere`; the call goes through with `confirm_money_elsewhere: true`. The shape of `cod_not_collected` / `confirm_no_collection` (`shipment-label-cod-not-collected.md`).

## How does the panel ask?
- The refused form is kept in the session (`pg_refund_elsewhere_keep()`), a warning is shown and the screen asks in the confirm dialog; yes sends the same form with the amount it asked about. Another amount by then asks again (`pg_refund_elsewhere_asks()`).
- A confirmed refund writes one Activity Log line naming the invoice.

## What counts as elsewhere?
- `pg_refund_elsewhere()`: receipts recorded for the order or allocated to its invoice, less what stands on that invoice or unallocated. Only the part of the refund beyond the money still there: 100 paid, 40 elsewhere, a refund of 60 asks nothing, one of 70 names 10.
- A receipt that paid several orders at once: its other invoices count only as far as this order's own payment is no longer covered.
- Named with its currency's code; counted in the receipts' currency when they share one, else in the order's. Gift card money is left out.
- What went back is the larger of `orders.refunded_amount` and the payments recorded for the order; a payment that only records a refund made already asks nothing.
- Known limit: a receipt larger than the order that names no order loses its tie when it is freed whole, so it is not found.

## What does the other invoice show after a confirmed refund?
- It stays Paid, while the account owes the amount again: nothing is undone silently. The words of the question say so; "Remove allocation" is the way by hand. Open: #19909.

Tests: `tests/refund_money_elsewhere_test.php`.

Related: order-returns-refund.md, order-screen-opened-earlier.md, store-credit-refunds.md, docs/memory/erp/erp-free-over-allocated.md
