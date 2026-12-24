---
name: payment-no-payment-unheard
description: No payment goes unheard: a second payment of an order is told to the shop for every driver, and a payment that was started is asked about before its order is closed
module: payments
---

## What does a second payment of an order do?
- A signed message about a taken payment that names an order of this shop, while the order keeps another payment, writes a log line and raises one `payment_notice` alert with the order, the amount and the service's own payment number. The order is not changed.

## When is a started payment asked about?
- A payment that was started is always asked about before its order is closed.

Related: commerce/payment-callback.md, commerce/payment-lost-answers.md, commerce/payment-driver-paytr-attempts.md
