---
name: no-tax-outside-the-tax-area
description: The line "No tax: delivered to {country}, outside the shop's tax area." on an order: when it shows, where, and why an order from before the tax reason may stay silent (#19882, #21465)
module: vat_checkout, store_zones
---

## When does an order say that it was sent outside the tax area?
- An order whose lines keep a tax reason is decided by it (`papers-follow-the-tax-reason.md`): the rest of this section is for one without.
- On an online order that is neither exempt nor under the reverse charge, for each line that is taxed, costs something, has a stored rate of 0 and whose address (the recipient's, else the billing one) is in no tax zone and, with "Rates by the buyer's country" on, in no listed member state. Each country is named once (`pg_tax_outside_countries()`, pure).
- Not for the shop's own country, a zone of 0 %, a product of 0 %, a line collected at the shop, a deleted product, a line without a stored rate (tax off), a counter sale or a marketplace order.

## Where does it stand?
- Where the reverse charge note stands: the order preview, the receipt and its e-mails, My Account's order page (all through `pg_vat_customer_billing()`'s `note`, so a layout that prints `$vat_note` has it), View Order (row "Tax"), the printed order, and the ERP invoice's and credit note's note (`erp_order_invoice_notes()`).
- The invoice's note is written in the order's language, whoever issues it. A Turkish store's invoice keeps its empty note: it goes to GİB as a reason.
- The order is not "Tax-Exempt". The Order View widget has no field for the note (#19883).
- The sentence a country's law asks for is the shop's own, in its invoice template.

## Why may an order from before the reason stay silent?
- It keeps its rate and not its zone: a zone of 0 % and no zone are both 0. The zones are read as they are now, so from the moment a tax zone lost a place nobody can tell for the orders before it.
- `pg_store_tax_area_shrunk()` keeps that moment (`config_text` row `tax_area_shrunk_at`): a zone deleted or narrowed, a state or country taken out. An order placed before it says nothing; its issued invoice keeps the note. New code that takes rows out of `tax_zones_*_xref` goes through `pg_store_tax_area_take()`.
- Orders from before 2026.11.0 have no `order_items.tax_rate` and stay silent.

## What is left out?
- All Tax Zones does not name the countries a shop sells to without a zone: a piece of its own.

Tests: `tests/tax_outside_area_test.php`.

Related: docs/memory/commerce/papers-follow-the-tax-reason.md, docs/memory/commerce/eu-vat-customer-views.md, docs/memory/commerce/eu-vat-reverse-charge-lines.md, docs/memory/commerce/product-tax-rate.md
