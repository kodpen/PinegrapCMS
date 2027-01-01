---
name: api-storefront-cart-unanswered-payment
description: A customer whose cart is closed by a payment nobody can ask about starts a new cart with POST /storefront/cart; what the answers tell of the waiting payment, and to whom (#24014)
module: order_under_payment, cart_saved
---

## Can the customer go on shopping over the API?
- Yes: `POST /storefront/cart` leaves the order that carries the mark (`commerce/payment-unanswered-mark.md`) and starts a new cart, as another visit does on the website.
