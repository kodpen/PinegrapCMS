---
name: tax-named-parts-zone
description: Where a tax zone's named taxes are typed: the Taxes part of the tax zone form, the All Tax Zones list, `taxes` on the API's tax zone routes and the assistant, `taxes` in a region file's zone
---

## Where are a tax zone's named taxes written?
- In the Taxes part of the tax zone form, as `taxes` on the API's tax zone routes and in the assistant's proposal, and as a `taxes` key in a region file's zone. Every one goes through `includes/fn/tax_parts.php` and keeps `tax_zones.tax_rate` as their sum.

Related: docs/memory/commerce/tax-named-parts.md, docs/memory/ui/tax-zone-shared-form.md
