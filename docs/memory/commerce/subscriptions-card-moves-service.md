---
name: subscriptions-card-moves-service
description: "Update card" after the shop changed its payment service saves the card at the new one and moves the subscription there: the switch, held renewals, the old card, what each driver can do
module: subscription_card_move, subscriptions_account
---

## Where does "Update card" save the card after the shop changed its payment service?
- At the service of the chosen Payment Gateway, when it can take the subscription over (`pg_subscription_card_move_target()`); charged there from its next date. Price, currency, dates, tries and history stay (#19410, option 1; PR #20202). My Account and the failed payment's mail link open the same page (`pg_subscription_card_open()`).
- Else as before at its own service (`update_card`), also when the new one refuses the site's keys. Its account does not have the customer: `new_card` there (`subscriptions-card-of-earlier-account.md`). None works: "cannot be changed online at the moment. Please contact us."

## Which service can take a subscription over?
| Driver | Its page saves a card without a payment | Takes a subscription |
|---|---|---|
| Stripe | Checkout in setup mode (`off_session`) | with its secret key, any currency |
| iyzico | card management page, `validateNewCard` | "Stored-card renewals allowed by iyzico" on, both keys, a currency of `pg_payment_iyzico_currencies()` (the base one through the protected currency) |
| PayPal, PayTR, Pay with iyzico, legacy gateways | no | never |

- Driver operations: `new_card($subscription)` → redirect with `state.page`; `new_card_result($subscription, $page)` → `saved`, `none` or a failure (not told). An add-on defines both.

## When does it move?
- Only when the new service itself says "saved" (`pg_subscription_card_move_settle()`), asked at the customer's return (`subscription_card.php?…&r=1`, GET or POST), on Stripe's `setup_intent.succeeded` with metadata `new_card`, and by the daily job before the renewals (pages of the last two days).
- Driver, `card_ref` and last four change in one UPDATE inside the renewal's row lock. Repeated answers change nothing.
- `pg_subscription_customer_io()` joins `pg_subscription_card_move_io()` with `+`, where the first of a shared name wins: a skip's step called `move` hid the card's. A test holds the names apart.
- The page's name is kept sealed in the event `card_move_opened`; `card_moved` holds "iyzico > stripe"; `card_move_dropped` why a saved card was not used. No schema change.
- Left or refused page: nothing changes, the old card goes on.

## What while a renewal is open at the old service?
- Held (`next_charge_at` 0) or sent without an answer (the `renewal_sent` note): the card page is not opened ("A payment of this subscription is still being settled …"). One that became open meanwhile drops the move, and the new service forgets the card. So a date is charged once, by one service.
- A payment the old service reports after the move raises the usual "unrecorded" alert (`$io['came_from']`).

## What becomes of the old card?
- The old service forgets it (`subscription_cancel`), unless another running subscription is charged to it (`pg_subscription_card_is_shared()`); a failure is logged. Refunds go by the order's `payment_driver`, so earlier renewals are refunded where they were paid.
- Two subscriptions on one card move one by one.

## Where is it shown?
- The subscription's page: "moved from iyzico on …" and the history. API and webhooks: `payment_service` (the driver's key).

## What follows documentation only?
- iyzico's documentation has no page about its card page; its Java library reads the cards by the page's token. How that GET is signed differs there, so a request refused for its signature is asked once more the other way.

Tests: `tests/subscription_card_move_test.php`; a sandbox with stand-ins for both services.
Related: docs/memory/commerce/subscriptions-provider-keys.md, docs/memory/commerce/subscriptions-account.md, docs/memory/commerce/subscriptions-iyzico-replaced-card.md
