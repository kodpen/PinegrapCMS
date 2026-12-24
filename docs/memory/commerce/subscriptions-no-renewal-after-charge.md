---
name: subscriptions-no-renewal-after-charge
description: A paid order whose subscription will not renew (Stripe classic, iyzico without stored-card renewals, a profile the service did not make): who is told and how it is decided
module: order_receipt_notes, subscriptions
---

## Which paid orders are told that their subscription will not renew?
- An order that charged a card and sold a subscription nothing will charge again: no subscription row, no recurring profile, and more than one payment was sold.
