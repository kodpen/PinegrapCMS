---
name: tax-named-parts-doors
description: Which door writes the named parts of an order's tax (checkout, express order, counter sale, API, renewal, charges, refunds, returns), when, and when a deleted line takes its parts with it
module: tax_parts
---

## Who writes the parts of an order's tax?
- Every door that writes `order_items.tax_total` or the tax of an order's charges writes the names' amounts beside it, through one function. A zone without names stores no rows.

Related: docs/memory/commerce/tax-named-parts.md
