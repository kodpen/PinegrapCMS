---
name: order-receipt-membership-and-renewal
description: What a completed order's receipt says of a membership it sells and of a subscription that will not renew because no card was saved; the shop's bell, log line and order note for the latter
---

## What does the receipt say of a membership the order sells?
- The receipt of an order that sells a membership says the member number and where the membership is opened.

## What is said when a subscription was sold and no card was saved?
- Where the shop runs the renewals itself (iyzico, Stripe), an order that charges nothing today completes without a card, and no subscription is started. The customer reads on the receipt page, in its plain text and in the order e-mail that the subscription will not renew by itself. The shop gets one bell, one line in the log and a note on the order screen. The order completes as before.
- The rule is `pg_subscription_checkout_card_step()`, no second one; an order whose card was saved says nothing.
