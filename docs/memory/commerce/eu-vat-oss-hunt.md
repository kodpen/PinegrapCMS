---
name: eu-vat-oss-hunt
description: Bug hunt of the EU VAT id check, the checkout's reverse charge and its order, receipt and API views (2026-12-17): nothing to fix, what read clean, the goods-delivery question left for a decision
module: vat_check
---

## Which area was hunted?
- `includes/fn/vat_check.php` and `vat_checkout.php`, their callers (billing information, express order and its submit, Order Preview, Order Receipt and its e-mails, View Order, Print Order, the ERP invoice note, the ERP account card's check, API `orders`), with a look at `tax_eu_rates.php` and `tax_oss_report.php`, already hunted in `tax-zones-hunt.md`.

## What was fixed?
- Nothing: no fault was found that a hunt may fix without a decision. The tests of the area (`php tools/test.php vat`, `tax`, `oss`) pass.

## What read clean?
- VAT id cleaning (`pg_vat_id_clean()`): spaces (a no-break space too), dots, dashes, slashes, lower case, a typed `GR` prefix and the ISO country `GR` both become `EL`, an id typed without its prefix takes the billing country's, a French key that looks like another prefix (`AT123456789`) stays French.
- VIES answers (`pg_vat_check_map()`): refusals in the body with any status, timeouts and error statuses are `unavailable`, never cached, and the order is taxed with a notice; valid and invalid answers are kept a day with the time of the first check.
- Reverse charge (`pg_vat_exempt_decision()`): only for a confirmed id of the billing country, both countries member states and different; a site outside the EU never exempts.
- The tax-exempt box is drawn unticked on an order a VIES id made exempt, on the billing form and both express order paths; the posted box counts only where the store offers it.
- The OSS report's money stays in integer minor units, euro conversion uses `round()`; refunds and shipping are left out by design (`tax-oss-report.md`).

## What was left?
- An open question, not a fix: the reverse charge follows the billing country only. A buyer with a confirmed VAT id of another member state whose goods are delivered to a recipient in the shop's own member state gets the whole order without VAT, though goods that never leave the seller's state are a domestic sale. Whether the exemption should drop for such lines is a tax rule for the owner; it was asked in the hunt's PR.
