---
name: named-tax-parts
description: Plan (owner 2026-12-24, poll 477): a tax zone holds any number of named taxes (GST + QST, CGST + SGST), an order keeps each one's amount, every paper and report names them; steps NT1-NT8
priority: 6
---

## Why?
- Owner (2026-12-24, poll 477): "Adlı vergi bileşenleri, sayı sınırı yok". Record, tables and the split rule: `workflow/decisions-made-schema-103.md`.

## What holds for every step?
- One module, `includes/fn/tax_parts.php`: the taxes of a zone, the split of a line's tax, the parts of an order. No door reads the two tables itself.
- Sums stay where they are (`tax_zones.tax_rate`, `order_items.tax_total`, `orders.tax`). A zone with no rows is one tax without a name: nothing changes on a running site.
- An order prints what was sold: the names and rates of its own rows, never the zone's of today. An order with no rows prints its one line as before.
- A refund or a return takes each name's share of what it gives back, by the same spread.

## How are the screens put together?
- Tax zone form (`add_tax_zone.php`, `edit_tax_zone.php`): the Tax Rate box becomes a part "Taxes", a list with Name and Rate (%) on each row, "Add tax" under it, a row's remove button, and the total rate as a read-only line under the list. One row with an empty name is today's zone; the zone list shows the names beside the rate.
- Cart, checkout, order pages, receipt, order e-mails and the invoice: where one tax line stood, one line a name with its rate ("GST 5 %", "QST 9.975 %"), in the zone's order; the total tax line stays when there are two or more.
- Tax report: a row a name within each zone, with the sum as today.

## Which steps are there? (claim as `[plan:named-tax-parts] NT1 — …`)
The plan's holder marks lines `free`; a line without the word waits. NT1 waits for its turn on the migration file, after the schema step of `shop-prices-with-tax` and TE1 of `tax-exemption-certificates`.

- NT1 (S) The two tables and the module. The schema step, in `baseline.sql` too, rerun twice; the pure split with red tests first: two and three names, a product's own rate, rate 0, one minor unit that does not divide, a currency without cents.
- NT2 (M) after NT1: the tax zone form and list, the zone's `taxes` on the API's tax zone routes, a `taxes` key in a region file's zone (`platform/install-region-files.md`). Screen check.
- NT3 (M) after NT1: writing the parts at every door that writes a line's tax: `update_order_item_taxes()`, the express order, the counter sale, `POST /orders`, a subscription renewal, the order's charges; refunds and returns.
- NT4 (M) after NT3: showing them: cart and checkout summary, order pages in the panel and My Account, receipt, e-mails, invoice, the order export, `tax_lines` on the API's order and its lines. Screen check.
- NT5 (S) after NT3: the tax report and its CSV by name. The One-Stop Shop Report does not change.
- NT6 (S) after NT3: the ERP invoice made from an order carries the names (`erp/erp-vat-per-rate-group.md`). If an ERP document cannot hold more than two taxes, ask the architect before building.
- NT7 (M) after NT2 and NT4: Canada's region file with each province's taxes, read at the tax office's own page and named in the file with the day, the 13 zones written with the federal tax alone (`workflow/decisions-made-product-391.md`); for a seller in India the HS code under the invoice line and the place of supply. India's rates are not in a region file: they hang on the product and on the seller's own state. The paper's title there: `commerce/papers-follow-the-tax-reason.md`.
- NT8 (S) after all, by the architect: `commerce/tax-named-parts.md`, the user-docs note, this plan deleted.

## What is not in the plan?
- Tax on tax; a tax for some products of a zone only; taxes by county or city looked up from an address.
- Names on the marketplace connectors' prices.

Related: docs/memory/workflow/decisions-made-schema-103.md, docs/memory/plans/tax-exemption-certificates.md, docs/memory/platform/install-region-files.md
