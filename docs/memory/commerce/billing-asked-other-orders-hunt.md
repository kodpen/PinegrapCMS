---
name: billing-asked-other-orders-hunt
description: Bug hunt of the other orders of an Order Preview that asks the billing details (2026-12-31, #24001): 3-D Secure, PayTR, tickets, pre-orders, invoice, cart reminder, API; fixed, clean, left
module: order_preview_billing, order_sent_again
---

## What was hunted?
- The Order Preview of a site without a billing page, classic and the designer's widget, with the kinds of order `order-preview-asks-billing-hunt.md` left untried. iyzico and PayTR were local stand-ins; no real service was asked.

## What was fixed?
- A signed-in buyer with a tax exemption certificate paid tax: the page never opened the exemption, as the billing page does. It has no box, so the certificate answers (`pg_order_preview_billing_exempt()`), also for an address typed on the page.
- "My billing address is the same as this shipping address." of the shipping step wrote the recipient's title and company too, and the page shows neither: another buyer's order said "Dr." and the recipient's firm. They go with the recipient's name now. The address follows that recipient when it is corrected later, where the page asks none (`pg_order_preview_billing_same_as_shipping()`).
- A buyer who had paid at PayTR came back to a receipt page without an order, and the checkout sent once more said "There are no items". `init.php` lets go of an order the service's message completed; the visit that started the payment now keeps it as its placed order (`pg_order_paid_while_away()`), on every checkout page. Another browser with the same cart is shown nothing.
- The widget of a converted classic layout had no radio for PayTR and the other driver methods: the label is drawn around its radio there, and filling the copied row emptied it (`_pg_op_fill_method_row()`).
- The country the page writes for the tax stayed on an order whose taxed line was taken out: the receipt named a country nobody had typed (`pg_order_preview_billing_drawn_place()`).

## What read clean? (sandbox, 2026-12-31)
- 3-D Secure and Pay With Iyzico paid and returned twice; 3-D Secure refused and sent again under another name: one order, one receipt mail, the contact under the last name.
- PayTR: the message twice, never back, refused and then paid offline, two attempts with different names (the last name counts, the second payment is told to the store).
- A ticket product and a pre-order; the automatic invoice of a guest and of a signed-in buyer: name, address and tax number as typed or on the contact.
- The abandoned cart reminder of a refused guest who takes marketing mail: to the typed address, cancelled once ordered. Its link in another browser asks the details again.
- The storefront API beside the page: it asks the whole address itself.
- An unpaid booking deposit is no cart (`cart-comes-back.md`); it is paid in the booking widget, not here.

## What was left?
- An order for another person carried the signed-in buyer's tax number and was invoiced to their firm (#24009): without a company it goes by no number now (`order-own-tax-number.md`), and its automatic invoice waits (#24028).
- A guest here gets no reminder: nobody asks about marketing mail (`order-opt-in-nobody-asked.md`), and the reminder is one.
- A VAT number confirmed on a billing page that is taken away while the cart is open stays for up to a day, also for another country typed here. Read only.
- Not walked: an event's reservation with places, a deposit in the booking widget.

Tests: `tests/order_preview_billing_test.php`, `tests/order_sent_again_test.php`, `tests/order_preview_widget_test.php`.

Related: docs/memory/commerce/order-preview-asks-billing-hunt.md, docs/memory/commerce/order-preview-asks-billing-rule.md
