---
name: order-under-payment
description: An order whose payment has started keeps its customer and its billing details until the payment service says what became of it; what a saved-cart link does meanwhile
module: payment_earlier, cart_link_owner
---

## Whose is an order while it is being paid?
- An order whose payment has started keeps its customer and its billing details. Architect (2026-12-25), on the owner's rule "whoever completes it" (`cart-link-order-owner.md`): whoever started the payment is the one completing.
- Taken: the order is completed for its own customer. Refused, cancelled or run out: the cart opens as any other. Still open, waiting for the buyer's money, or no answer: nothing on the order changes and the page says that this cart is being paid for and can be opened later.

Related: commerce/cart-link-order-owner.md, commerce/payment-asked-before-close.md, commerce/order-completion-from-payment.md
