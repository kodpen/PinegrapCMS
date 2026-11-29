---
name: bug-hunt-areas-tax-automatic
description: Bug hunt of automatic tax (TX1-TX3, night of 2026-11-29): the EU rate list, its change notice, the switch, the One-Stop Shop Report; one fault fixed, one issue, what read clean
---

## Which area was hunted?
- Area 3 of `bug-hunt-areas-9.md`, automatic tax: includes/fn/tax_eu_rates.php, includes/fn/tax_oss_report.php, oss_report.php, the "Rates by the buyer's country" switch in includes/settings/commerce.php and commerce.save.php, the notice's run in job.php.
- Also read for the hunt: `update_order_item_taxes()` and the buyer-country helpers of fn/ecommerce.php (held by another PR, read only), the steps 11.0.285 and 11.0.287, the bell line in includes/notifications.php.
- Rules checked against: `commerce/tax-automatic-rules.md`, `tax-eu-standard-rate.md`, `product-tax-class.md`, `tax-oss-report.md`, `tax-line-rate-renewal-import.md`, `order-currency-screens.md`.

## What did the hunt's PR fix?
- The One-Stop Shop Report added an order kept in another currency (`orders.charged_currency`, a market's order) as if its amounts were base minor units: in a lira store a euro order was divided by the euro rate once more, so its VAT showed at about a fortieth.
- Fix: `pg_oss_order_in_base()` now puts the order's discount, tax and each line's amount and tax in base at the order's own rate (`pg_order_base_amount()`, as the Order Report does) before they are grouped. Test: `tests/tax_oss_report_test.php`.

## Which issue was opened?
- #12363: Xero and QuickBooks pairing lists the EU standard rates only (`pg_accounting_sync_site_tax_rates()`), so a reduced-class line's rate (DE 7%) cannot be paired and its sale stays held. Outside the area's files.

## What was read clean?
- `pg_eu_vat_rate()` / `pg_eu_vat_rate_in()`: latest row on or before the day, EL as GR, false outside the list or before the first row.
- `pg_eu_vat_rate_changes()` with the notice title, its parse and the 256-character title column; the claim of `tax_eu_rates_seen` so one run tells; every rate in the list is exact in JSON.
- The switch is saved only when drawn (`ecommerce_tax_by_country_card`); `pg_product_tax_class_drawn()` follows it.
- `pg_oss_period()` and its picker values; the euro rate's direction (base units per euro); discount shares and the per-line VAT through `pg_order_line_charged_taxes()`; saved-for-later and later recurring lines left out.

## What was left?
- A non-taxable product's line in a member state is stored with its country and shows in the report at 0%; whether such lines belong in the OSS figures is a behaviour question, not raised.
- A period older than the 12 quarters or 24 months the picker offers can be opened by address; the picker then shows the current one selected.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/tax-oss-report.md
