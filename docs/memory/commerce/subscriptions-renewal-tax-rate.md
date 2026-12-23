---
name: subscriptions-renewal-tax-rate
description: Which tax rate a subscription renewal takes: today's, as the cart would for the first order's address, told 14 days ahead as a price change; how the renewal order's line is split
module: subscription_renewal
---

## Which tax rate does a renewal take?
- Today's: the rate the cart would take today for the product and the first order's address. A changed rate changes the amount, so the price notice tells it 14 days ahead (`subscriptions-price-notice.md`); a price and a rate changed together are one notice.
- Before the notice's date a renewal keeps the old amount and the old rate.
