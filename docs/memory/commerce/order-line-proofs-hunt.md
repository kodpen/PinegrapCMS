---
name: order-line-proofs-hunt
description: Bug hunt of an order line's proof (2026-12-28), from the shop's upload to the buyer's answer, the reminder and the hold on shipping; what was fixed, what read clean, what was left
module: order_proofs, order_proofs_buyer, order_proofs_mail, order_proofs_reminder, order_proof_panel, order_proof_ship
---

## What was walked?
- A print shop's order lines that wait for the buyer's yes: the block of View Order, the mails, `proof.php`, versions, the reminder, the shipping doors, the order pages, both APIs.

Related: docs/memory/commerce/order-line-proofs.md, docs/memory/commerce/print-shop-files-hunt.md
