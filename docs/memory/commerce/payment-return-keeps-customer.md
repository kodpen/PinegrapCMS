---
name: payment-return-keeps-customer
description: A payment return with nobody signed in completes the order for the account and contact it left with (submit_order.php), as the payment service's own message does
module: payments
---

## Whose is the order when the sign-in ended while the customer was paying?
- The order keeps the `user_id` and `contact_id` it left with: `submit_order()` reads them from the order when the request is a payment return and nobody is signed in. `pg_order_complete_from_payment()`, the way of the service's message, reads the same row, so both ways name one customer.
- Architect (2026-12-24): nobody is signed in by it, and the page the customer lands on shows what a guest sees.
