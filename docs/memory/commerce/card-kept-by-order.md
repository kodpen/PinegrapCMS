---
name: card-kept-by-order
description: What an order keeps of its card while a payment gateway is chosen, whether or not anything was charged, and where a saved card's digits come from when Stripe's message completes the order
module: ecommerce, subscription_card_saved
---

## What does an order keep of its card?
- With a payment gateway chosen, whatever the order charges: the last four digits, the card's type and its expiry, in the order and everywhere it is read.
