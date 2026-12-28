---
name: tax-exemption-certificates-hunt
description: Bug hunt of tax exemption certificates, from the contact card over the checkout and the order to a renewal: what was fixed, what read clean, what was left (PR #22550)
module: tax_exemption, tax_exemption_box, tax_exemption_card, subscription_exemption
---

## What was fixed? (PR #22550, 2026-12-28)
- The holder of a certificate typed the covered address after the checkout was drawn for another one, or in a layout without the box, and was taxed: the box left as drawn was read as a no (`pg_checkout_exempt_settle_open()`).
- The taxed line of a partly exempt order lost its member state in an exchange order, so the EU VAT report left its tax out, and an exchange of such lines alone was marked Tax-Exempt (`pg_order_follow_write()`).
- An exchange order of an exempt sale charged its delivery with tax once the certificate had ended: the shipping asked for a certificate of today, the goods did not (`pg_order_untaxed_recipients()`).

## What read clean?
- The last day in the site's time zone, no last day, two certificates for one place, a whole country and a state.
- The counter sale and Create Order, reorder, the receipt, View Order, the print, the invoice's note, the tax report.
- The renewal and its price notice, an address change, the customers' `tax_exemptions` of the API, the import, the export, the privacy export, the contact's merge, erase and every delete.

## What was left, and why?
- "No certificate on file" in View Orders, the export and the API order is PR #20844's.
- The storefront checkout keeps an unanswered box as a no within one call: PR #22444 has the fix.
- A payment return that lost its session (`pg_session_payment_find()`) does not bring back how the box was answered. It can happen only in the first day after an update that gave the site its own session cookie.
- Decided, no fault: an ended certificate leaves the box open while "Only for customers with a certificate" is off; a renewal within its notice stays exempt; "Allow tax-exempt" switched off ends no running subscription.

Related: docs/memory/commerce/tax-exemption-checkout.md, docs/memory/commerce/contact-tax-exemptions-table.md, docs/memory/commerce/order-follow.md, docs/memory/commerce/charges-of-an-untaxed-buyer.md
