---
name: preorder-out-question-speed
description: How a list asks whether a pre-order is out (pg_preorder_out_lately()) on a shop with a million orders: how often, what settles the usual shop at once, the figures on MariaDB and MySQL
module: preorder
---

## How is it asked whether a pre-order is out?
- `pg_preorder_out_lately()` asks the products and then the order lines sold on pre-order. The dashboard and the pick waves ask it several times in one request.
