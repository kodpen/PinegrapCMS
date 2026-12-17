---
name: eu-vat-oss-hunt
description: Bug hunt of the EU VAT id check, the reverse charge and its order, receipt and API views (2026-12-17): nothing fixed, what read clean, the per-line reverse charge sent to #16096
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
- The reverse charge followed the billing country only, so goods delivered to a recipient in the shop's own member state went without VAT. Architect (2026-12-17): the reverse charge is decided per line, not per order: a goods line whose recipient is in the shop's country is taxed; other lines and lines without a recipient stay exempt. The fix is bug #16096.
