---
name: order-line-proofs-model
description: The model of an order line's proofs (order_item_proofs, products.proof_required, includes/fn/order_proofs.php): versions, states and moves, when a line or an order waits, the signed link
---

## What holds an order line's proofs?
- One row a version in `order_item_proofs`, and the switch "Needs a proof before it is made" on Edit Product (`products.proof_required`).
