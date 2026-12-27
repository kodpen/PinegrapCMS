---
name: assistant-chain-order-can-now
description: What can_now of an order tells an assistant beside its steps: after_cancelled (unbill or return_inv), warning, note and why_not, the shop's own gaps on an invoice, no e-document provider
---

## What does can_now say of the time after a cancellation?
- `after_cancelled`: what an order that is still open will take for its invoice once an earlier step of the chain has cancelled it: `unbill`, or `return_inv` with the reason where the invoice can no longer be cancelled. It is there only while the order may be cancelled and has an issued invoice.
- Before, `documents` held the order as it stands alone, so an assistant asked to cancel an order and its invoice proposed the return invoice (#21843).

## Does the server take a return invoice after a cancellation?
- Not while the invoice could be cancelled: a `return_inv` step after an update to cancelled is refused towards `unbill`. This holds for a fully refunded order too, whose return invoice is proposed on a card of its own.
- Where the invoice cannot be cancelled (an e-Invoice at the tax office, locked books, a return written against it) the step is taken.
- A paper invoice the customer holds may take a return invoice; that is proposed only once the order is cancelled, as its screen offers it.

## What are warning, note and why_not?
- `why_not` stands only beside a step that is refused. A step that is offered carries `warning` (look at this before the press) or `note`; a document that is there has a `note` that it is issued, so no second one is offered.

## Whose address and tax number is missing on an invoice?
- `pg_invoice_seller_gaps_text()` names the shop's own, and Site Settings › General › Organization; the order screen, `can_now` and the change card say the same sentence. "Your address" was told as the customer's (#21841).

## What is said without an e-document provider?
- `erp_order_flow_state()` leaves the two e-document steps out, so `can_now` adds them as `unavailable`: no provider is selected, the order's screen sends none either, and where one is chosen (Site Settings › Accounting › E-Invoice) (#21842). Not where the orders have Paraşüt's own buttons (`ws_order_parasut_road()`), which need no provider.
- An `edocument` proposed without a provider is refused with the same sentence.
- No driver sends an e-Delivery Note (`send_waybill`); the row says so and whether the paper note is offered or issued already.

Code: `includes/workspace/change_order_advice.php`, loaded where it is used. Test: `tests/workspace_change_order_advice_test.php`.

Related: docs/memory/workspace/assistant-chain-order-documents.md, docs/memory/workspace/assistant-chain-apply.md, docs/memory/erp/erp-order-cancel-and-refund.md
