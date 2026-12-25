---
name: paypal-express-current-token
description: PayPal Express Checkout takes money only for the token its order holds now
module: payment_current, payments
---

## Which token may pay an order?
- The order holds the token of the PayPal Express payment it was last sent away with, and only a return with that token takes money. The visit's own list of tokens stays as the second check.
