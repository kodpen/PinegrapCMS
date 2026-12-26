---
name: quickbooks-one-piece-item
description: A line QuickBooks is sent as one instead of its quantity goes on a second NonInventory item of the product, "<SKU> (pg-<id>-sum)": which lines, its name, its pairing, returns
module: accounting_sync_quickbooks
---

## Which item does a line that goes as one go on at QuickBooks?
- A product's line that goes with Qty 1 at its amount instead of its quantity (`erp/erp-fine-unit-price-services.md`) goes on a second item of the product, NonInventory, named "<SKU> (pg-<product id>-sum)". The product's own item, which the shop may track as stock, is not touched by it.
