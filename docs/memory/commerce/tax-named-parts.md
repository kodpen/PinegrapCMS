---
name: tax-named-parts
description: The named taxes of a tax zone (GST + QST, CGST + SGST) and the amount of each on an order: tables tax_zone_taxes and order_tax_parts, and the one module that reads and writes them
---

## Where are a zone's named taxes and an order's share of each kept?
- In `tax_zone_taxes` and `order_tax_parts` (step NT1 of `plans/named-tax-parts.md`), read and written by `includes/fn/tax_parts.php` alone. A line's tax is counted at the summed rate and spread over the names, so the parts always add up to it.
