---
name: subscription-card-without-payment
description: Plan (owner 2026-12-23): a subscription whose order charges nothing today still saves the card on iyzico and Stripe, opens and renews; steps CS1-CS5
priority: 6
---

## What is asked?
- Owner (2026-12-23, poll 376): `workflow/decisions-made-product-302.md`. On a driver that runs renewals itself (`commerce/subscriptions-stripe.md`, `-iyzico.md`) a card is kept only with a payment. An order with a priced recurring line that charges nothing today (a coupon, a gift card, store credit took it to 0, or every such line starts later) so has no card: the first completes and never renews, the second is refused (`commerce/subscriptions-later-start.md`).
- Built: such an order saves the card with no payment, completes, gets its subscription rows and renews.

## What holds for every step?
- Read `commerce/subscriptions.md`, `-completion-paths.md`, `-later-start.md`, `payment-drivers.md` and the driver's own file first.
- No schema: the card is the row's sealed `card_ref`. A step that needs a column asks the architect.
- Only where the chosen driver can save a card. Every other method (legacy gateways, iyzico with stored-card renewals off, redirect methods) keeps today's behaviour: the order completes and the customer is told it will not renew.
- A card that cannot be saved is a failed payment: the order is not completed, the reason is at the payment method.
- Each rule is a pure function, test red first, no database. Neither service has a live run: the PR names under "Not verified" what follows its documentation only.

## The steps (claim as `[plan:subscription-card-without-payment] CS2 — …`)
- CS1 (S) `free` The contract. An optional operation `save_card` in `pg_payment_operations()` with its statuses (saved with `card_ref` and `card_last4`, redirect, failure) and one pure function that answers, for the lines, the driver and what is charged today: pay, save the card, or no renewal. `pg_subscription_checkout_starts_later_only()` becomes its caller. Nothing changes for a visitor yet.
- CS2 (M) `free` after CS1: Stripe. `save_card` makes the Customer and a SetupIntent (`usage` off_session) confirmed with the Payment Element in mode `setup`; `complete` takes the return after authentication; `notify` reads `setup_intent.succeeded` and answers the order and its `card_ref`, so the message's completion makes the rows too. `card_ref` as today.
- CS3 (M) `free` after CS1, beside CS2: iyzico, only while stored-card renewals are on. `save_card` stores the typed card (`POST /cardstorage/card`: e-mail and the card) and answers `cardUserKey|cardToken`. iyzico's documentation does not say that it checks the card with the bank: the PR says so, and a first renewal that fails takes the ladder as any other.
- CS4 (M) `free` after CS2 and CS3: the checkout, classic and one-page, and `submit_order.php`. See the screens below. The refusal of a later-start order stays only where the driver cannot save a card. The shop's bell and the "will not renew" sentence of the interim fix no longer fire when a card was saved.
- CS5 (S) close-out: the subscription files of `commerce/` corrected, this file deleted.

## How are the screens put together?
- Checkout, total 0 with a priced recurring line: the payment methods stay shown, only those that can save a card or that the shop offers anyway. Above the card fields one sentence: "Nothing is charged today. Your card is saved and charged {amount} on {date}."
- Receipt page, its plain text and e-mail: the same sentence in the past tense, with the card's last four digits.
- The order screen in the panel: in the payment card a line "Card saved, nothing charged" with the last four digits; no transaction number. Copied from the payment card as it is drawn today; Screen check at 1440 and 390 px.

## What is not in it?
- A trial period as a product setting, proration, and a card saved outside an order.

Related: docs/memory/workflow/decisions-made-product-302.md, docs/memory/commerce/subscriptions-decisions.md, docs/memory/commerce/subscriptions-later-start.md
