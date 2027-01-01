---
name: order-tax-number-correction
description: "Correct the tax number" on View Order: staff put a placed order's own tax number and office right until a document was issued; the checks, the trail, the held automatic invoice asked again once
module: order_tax_edit
---

## Can a mistyped tax number of a placed order be put right?
- Yes (architect, 2026-12-25; #20880): "Correct the tax number" (or "Add a tax number") in the billing block of View Order opens `edit_order_tax_number.php`. Rules and write: `includes/fn/order_tax_edit.php`. Who may open the order may correct it; the right is asked again at the save.
- Why: the order keeps its own number (`order-own-tax-number.md`), so correcting the contact card no longer reached it, and an automatic invoice held by a typing mistake could only be issued by hand.

## Until when?
- `pg_order_tax_edit_refusal()`: a completed or exported order from which no document was issued that is not cancelled (`pg_order_tax_edit_document()`: an ERP sales invoice, a delivery note, a Paraşüt invoice or shipment, a try without an answer too). View Order and the screen say why in one sentence. "Invoiced outside Pinegrap" does not close it.
- A return does not open it again: the invoice stands.

## What is checked and written?
- The checkout's checks: 20 and 100 characters, a Turkish billing address 10 or 11 digits; an order without a billing country is held to the store's.
- An emptied number takes its office with it and the order goes by the contact card again; the screen and the message say so. One that names another person than the card goes by none then (`order-own-tax-number.md`): the screen, the message and the row on View Order say that instead.
- Under the order's ship mark lock and the invoice's lock, so no invoice is issued with the old number meanwhile. Somebody else's change since the form was drawn is named and refused once.
- One `update` line of the order in the audit trail with `tax_number` and `tax_office`, old and new; the erasure empties both keys (`pg_privacy_erase_audit_fields()`). The site log names the order, not the numbers. `last_modified_timestamp` moves. The card and the ERP account are not touched.

## What happens to the held automatic invoice?
- `pg_order_tax_edit_asks_again()`: only where the numbers differed before and agree now, `pg_erp_auto_invoice()` is asked once more; with "once the order is shipped" only when something of the order has left. The ERP's line on the difference links to the screen.

## Which test covers it?
- `tests/order_tax_edit_test.php`.
