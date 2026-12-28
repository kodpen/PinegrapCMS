---
name: erp-tax-names-zones-and-second-tax
description: ERP tax captions (erp_tax_label, config.erp_tax_name), the zone rate for store and account sales, and the second tax (4.75): columns, SQL helpers, captions, the e-document limit.
---

## How is the tax named on screens and documents?
- Every caption that names the tax comes from `erp_tax_label($which)` (`includes/erp/products.php`): with `config.erp_tax_name` empty, the VAT strings with their own translations (`VAT`, `VAT Amount`, `Calculated VAT`…); with a name (Sales tax, GST), the name set into a phrase (`{var:1} amount`). The name is printed as typed, never translated (step 4.72).
- No `lang('VAT')` on a new ERP screen: pick a `$which` (tax, amount, rate, percent, calculated, deductible, report, invoice_tax, included, excluding, subtotal_excl, added).
- A new site starts with its country's name for it (GST, Sales tax; `commerce/four-tax-countries-hunt.md`).
- The counter sale's `local_sale_tax_label()` defers to `erp_tax_label()` once a name is set. Withholding keeps its own Turkish caption (erp-vat-withholding).

## Which rate does a product without its own rate get?
- The ERP answers as the checkout does for the same address (owner poll 29, TZ2): a state no zone names takes the whole-country zone's rate where there is one, 0 where there is none (`commerce/zone-whole-country.md`).
- Sold from the store: `erp_store_zone_rate()` = `pg_shop_zone_rate()`, the zone of the store's country and its state (`ORGANIZATION_STATE`) whenever the site knows it, as core `get_default_tax_rate()` (`commerce/shop-own-tax-rate.md`). `erp_default_tax_rate()` is the same as a float.
- Sold to an account: `erp_account_zone_rate($account_id)` through the pure `erp_account_zone_rate_source()`: no country on the card → the store's rate; a state the site knows → the lookup; no known state where the country is drawn by state only → the store's rate at home with no state typed, else 0; otherwise the lookup.
- `erp_zone_state($state, $country)`: the code of the country's state with that code or name, '' when unknown. Before TZ2 it returned a code only when a zone named the state.
- `erp_country_has_state_zones()`: drawn by state only, some state in a zone and no whole-country zone (pure `erp_zone_drawn_by_state()`). Tests: `tests/erp_tax_zone_rate_test.php`.

## How does the second tax work (4.75)?
- For places that charge two taxes on the same net (Canada: GST + PST). The store names it (`config.erp_tax2_name`); `erp_tax2_enabled()` = a name and the columns (`erp_invoice_lines_have_tax2()`). A document that already carries one keeps showing it after the name is cleared.
- Name cleared while a quote, draft, purchase order or repeat still carries the rate: making or issuing the invoice is refused with the line and the rate (`erp_manual_lines_build()`, PR #22896). Before, the invoice was written without it: a quote of 1,120.00 became 1,050.00 and nothing said so. A return takes its parent's rate whatever the name. The form draws no such field then, so its save writes the lines without it and shows the lower total.
- Line: `tax2_rate`, `tax2_amount` (the second tax's part) and `tax_total` = both taxes, so the ledger and every total read unchanged. Header: `tax2_total`. Where VAT must stand alone: `tax_total - tax2_total`.
- A new line or header write appends `erp_tax2_line_sql($line)` / `erp_tax2_total_sql($totals)` (both empty before the upgrade).
- The column over a line's tax amount is `erp_line_tax_label($which, $has_tax2)` ("VAT + PST"): the amount holds both, so "VAT" alone would be wrong. The rate is printed with `erp_percent_text()` for each ("%5 + %7").
- Withholding comes from the first tax only. A sale with a second tax is not issued while an e-document provider is active (`erp_invoice_issue()` and the API's issue refuse): a Turkish e-document knows VAT and GİB's own taxes only. A purchase bill never goes to the provider and is issued with it (PR #13671).

Related: docs/memory/erp/erp-vat-withholding.md, docs/memory/erp/erp-invoice-editor-catalog-offers.md
