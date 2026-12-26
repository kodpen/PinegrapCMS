---
name: xero-one-piece-item
description: A line Xero is sent as one instead of its quantity goes on a second untracked item of the product, code "<SKU> (pg-<id>-sum)": which lines, its code, its pairing, credit notes
module: accounting_sync_xero
---

## Which item does a line that goes as one go on at Xero?
- A product's line that goes with Quantity 1 at its amount instead of its quantity goes on a second item of the product that Xero does not track as inventory. The product's own item takes every line that divides and every line of a single piece.

Related: docs/memory/api/xero-sync-driver.md, docs/memory/erp/erp-fine-unit-price-services.md
