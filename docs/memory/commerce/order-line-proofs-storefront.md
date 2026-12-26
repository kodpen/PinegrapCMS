---
name: order-line-proofs-storefront
description: Proofs of a buyer's own order over the storefront API: what the order's answer says of each line, the file's bytes, the answer (approve, ask for changes), whose orders
module: order_proofs_buyer
---

## Which routes does a shop front of its own call?
- `includes/api/resources/storefront_proofs.php`: the versions of an order's lines, a version's file and the buyer's answer, for the shopper of the customer token alone.

Related: docs/memory/commerce/order-line-proofs-api.md, docs/memory/commerce/order-line-proofs-buyer.md, docs/memory/api/api-storefront-customer-addresses-returns.md
