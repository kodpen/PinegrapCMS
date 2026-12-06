---
name: bug-hunt-areas-product-customs
description: Bug hunt of product customs data (2026-12-06): what was read, the faults fixed, what read clean
module: product_customs
---

## What was the area, and what was read?
- `includes/fn/product_customs.php` and where the label drivers read the HS code and origin country, with their tests.

Related: docs/memory/commerce/product-customs-fields.md, docs/memory/commerce/carrier-label-customs.md, docs/memory/workflow/bug-hunt.md
