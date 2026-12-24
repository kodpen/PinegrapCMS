---
name: subscriptions-card-moves-service
description: "Update card" after the shop changed its payment service saves the card at the new one and moves the subscription there: the switch, held renewals, the old card, what each driver can do
module: subscriptions_account
---

## Where does "Update card" save the card after the shop changed its payment service?
- At the service of the chosen Payment Gateway, when that one can (table below). The subscription is charged there from its next date; price, currency, dates, tries and history stay (#19410, option 1).

## Which service can take a subscription over?
| Driver | Saves a card on its own page without a payment | Takes subscriptions |
|---|---|---|
| Stripe | yes, Checkout in setup mode | always |
| iyzico | yes, its card management page | while "Stored-card renewals allowed by iyzico" is on |
| PayPal, PayTR, Pay with iyzico, legacy gateways | no | no |

Related: docs/memory/commerce/subscriptions-provider-keys.md, docs/memory/commerce/subscriptions-account.md
