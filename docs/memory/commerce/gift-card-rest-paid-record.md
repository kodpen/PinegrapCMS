---
name: gift-card-rest-paid-record
description: What a customer paid afterwards for the part the gift cards left short is kept as an order_refunds record row of type gift_card_rest_paid and owed back by a cancellation and a return
module: ecommerce, order_refund_state
---

## Where is the money a customer paid for the gift cards' shortfall kept?
- In an `order_refunds` row of `refund_type` `gift_card_rest_paid`, `amount_cents` 0, its `notes` reading `Gift card rest paid: N` (never translated; N in minor units of the order's currency). Payment Received writes it.
