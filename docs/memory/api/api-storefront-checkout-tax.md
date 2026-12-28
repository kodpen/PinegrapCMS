---
name: api-storefront-checkout-tax
description: Tax number, VAT id and tax exemption certificate at a storefront API checkout: when the EU's service is asked, when an exemption is taken off and what the shopper is told
---

## How does the tax number work?
- Checked before anything is written: `pg_order_tax_number_error()` (shared with `express_order.php`), then the EU's VAT service; a refused number is 422 and changes nothing. `pg_vat_checkout_apply()` then settles the exemption as on the website. A rehearsal does not ask the service.
- A service that does not answer is waited for once in a request (`pg_vat_check_unanswered()`); the next request asks again.
- The website keeps in the visit that a customer turned a certificate's exemption off; a call has no visit, so a valid certificate always exempts. `api_storefront_checkout_tax_write()` forgets that answer within the call too, else it would tell a total with tax that the next call does not.
- A VAT id confirmed over a day ago is asked again (not in a rehearsal), and a certificate that ran out or does not hold there takes the exemption off: a `warning`, code `vat_id` or `tax_exempt`.

## Tests?
- `tests/api_storefront_checkout_test.php`.

Related: docs/memory/api/api-storefront-checkout-totals.md, docs/memory/commerce/eu-vat-checkout.md, docs/memory/commerce/tax-exemption-checkout.md
