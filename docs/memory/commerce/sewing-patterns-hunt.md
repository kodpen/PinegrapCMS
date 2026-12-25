---
name: sewing-patterns-hunt
description: Bug hunt of a shop that sells sewing patterns as files, fabric by the half metre and kits to many countries (2026-12-25): what was fixed, what read clean, what was left
module: order_access_account
---

## How does a shop sell fabric by the half metre?
- `order_items.quantity` and the stock are whole numbers, so the unit is the half metre: 2.5 metres are 5 pieces of a product named and priced for 50 cm.
