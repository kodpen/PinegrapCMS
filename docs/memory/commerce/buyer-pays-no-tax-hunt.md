---
name: buyer-pays-no-tax-hunt
description: Bug hunt of a buyer who pays no tax (2026-12-24, PR #19854): express orders with a VAT id were never placed, an old VIES answer is asked again, the reason on receipts, invoice and credit note
module: vat_checkout
---

## What did the hunt follow?
- On a sandbox, a US shop in dollars and a German shop in euro: a school with the tax-exempt box, a French company with a VAT id, private buyers in Germany, France and Switzerland, an id given up between two steps. Express order and classic checkout to the receipt, ERP invoice, part return, One-Stop Shop Report and API.
- Prices are always kept without tax (`tax-automatic-rules.md`): a shop with prices that include tax does not exist yet, so that half of the story could not be walked.

## Why was an express order with a VAT id never placed?
- `submit_order.php` sends an order back while its form holds a notice, and `pg_vat_checkout_apply()` put "VAT id verified ..." (or "VIES could not confirm ...") on that form at every submit. The page came back with the notice, without an error.
- `pg_vat_checkout_notices_take()` takes them off first and they return only when another check sends the order back. When the check ended the exemption of the total the customer last saw, the notice stays once: an instalment payment skips the "total has changed" check.
- The classic checkout was not hit: its preview clears notices when drawn.

## When is a VAT id asked about again?
- An open order's answer a day old (`pg_vat_order_stale()`) is asked again on the preview page and at the submit (`pg_vat_order_recheck()`). No longer valid, or VIES down: taxed, with a notice. Before, the billing page's answer held for as long as the cart was open.

## Where does a placed order say why it has no tax?
- Receipt, its e-mails and My Account's order page: as sold, whatever Allow tax-exempt is now. My Account's page had no reverse charge note.
- ERP invoice: the reverse charge, or "Tax-Exempt" for the box (`erp_order_invoice_notes()`); a Turkish store writes its own, as the note goes to GİB as the reason of codes 250 and 350. A return's credit note says the same while a line without tax comes back (`erp_order_return_notes()`, read from the order: an issued invoice's note is the store's own).
- API `orders`: `tax_exempt`.

## What about the tax number box?
- My Account's profile and the contact card cut it at 11 characters, a French VAT id has 13; outside Turkey it read "VKN / TCKN" there, at the checkout and on the printed order.
- The starter site's checkouts (layouts 179, 256, 497, 1076) had no box, so no reverse charge was possible: they ask it in a Turkish or EU store (`pg_vat_tax_boxes_offered()`). A running site's own layout is not touched.

## What was left as issues?
- #19878 renewals of a ticked tax-exempt box stay exempt for ever (a VAT id is asked again: `subscriptions-renewal-vat-id.md`); #19879 no certificate behind the box; #19883 the Order View widget has no reverse charge note.
- Built since: a sale without tax at the counter (`counter-sale-tax-exempt.md`), the reason on an order outside the tax area (`no-tax-outside-the-tax-area.md`), the shipping without the tax inside it (`charges-of-an-untaxed-buyer.md`).

Tests: `tests/buyer_pays_no_tax_test.php`.

Related: docs/memory/commerce/eu-vat-checkout.md, docs/memory/commerce/eu-vat-customer-views.md
