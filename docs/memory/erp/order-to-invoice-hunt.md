---
name: order-to-invoice-hunt
description: The bug hunt of an order turned into an invoice and walked on to its delivery note (order_bridge.php, order_flow.php, PR #12714): the four faults fixed, what was read clean, what was left
---

## Which area was hunted?
- `order-to-invoice` of a hunt round (`bug-hunt.md`): `includes/erp/order_bridge.php`, `includes/erp/order_flow.php`, `erp_order_flow.php`, `add_erp_invoice.php` (Invoice an Order) and the order screen's Invoice and delivery documents card.

## What did PR #12714 fix?
- The automatic invoice's minimum (home currency) was compared with an order total in the charged currency: a 10.00 USD order was weighed as 10.00 at home. Now `pg_order_base_amount()` first (`erp-auto-invoice.md`).
- The card's return step printed "{refund} was refunded, and return invoices cover {returned}" with the home symbol for an order charged in euros: `erp_order_flow_refund_cover_reason()` prints the invoice's currency.
- Invoice an Order's picker showed each order's total with the home symbol: `erp_order_amount_out()` uses the charged currency.
- Only the card tied a delivery note written before the invoice to it; Invoice an Order, the API and the till left it "not invoiced" with no ship date or carrier on the invoice. The writer does it now (`erp_order_invoice_take_waybill()`, `erp-order-documents-flow.md`).

## What was read clean?
- One invoice per order: the named lock around the look and the write, the billable status checked in the writer, the auto-invoice refusal answered as invoiced when the other request won.
- Totals: the discount spread by line weight and the VAT taken again per rate, the kurus tie-back to `orders.tax`, the charge lines kept reachable, the gift card added back and settled, the expected total check before a number is taken, the period lock before the transaction.
- The card's Next button: first unfinished step that can run, a blocked step stops, a waiting e-document does not hold the delivery note, a cancelled order's forward steps set aside, a stale page refused.
- A double click on the card's buttons: the panel's global just-sent guard.

## What was left?
- Two delivery notes for one order from two requests at once: `erp_waybill_create()` and `erp_waybill_invoice()` take a lock, so the second is told that the note or the invoice is there (`core/pressed-twice-hunt.md`).
- Screens: Invoice an Order and the documents card opened on a sandbox, light and dark, 1,440 and 390 px; no layout fault. Fault 4 walked there: note first, then Invoice an Order, the note tied and its ship date and carrier on the invoice.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-order-documents-flow.md, docs/memory/erp/erp-auto-invoice.md
