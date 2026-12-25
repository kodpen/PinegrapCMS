---
name: subscriptions-iyzico-replaced-card
description: Which card an iyzico renewal charges when a customer has several subscriptions: replaced, shared, removed or unreadable card; when a card is deleted at iyzico
module: subscription_renewal
---

## Which card is charged after the customer replaced one, with other subscriptions in the wallet?
- `pg_payment_iyzico_changed_token()` leaves out the cards the customer's other live subscriptions (active, past due, paused) are charged to; `cards_elsewhere` is handed in on every renewal. Exactly one card left: that one is charged and kept as the new `card_ref`.
- None or more than one left: the stored card while iyzico still has it, else "The stored card is no longer at the payment service. The customer needs to enter a card again." and the retry ladder. No card is guessed.
- While the stored card is still in the wallet another one is looked for only after the card page was opened (`subscriber-card-expires-hunt.md`).
- Before, a stored card that was gone was followed only when the whole wallet held one card: a customer with a second subscription fell into the retries with a good card entered.

## The customer removed the card and entered none: is the other subscription's card charged?
- No. The one card left belongs to another subscription, so there is no candidate. Before, it was charged. An ended or cancelled subscription keeps no card back.

## Two subscriptions on one card: who follows?
- Both. The first renewal that pays with the new card writes it to the others that stored the same old card (`pg_subscription_renewal_card_followers()`, `$io['card_follow']`), when the old card is gone from iyzico (`raw.stored_card` = `gone` in the driver's answer) or when the card page was opened for that other one too.
- It has to be written then: at the second one's turn the new card is already "another subscription's", and nothing tells that from a removed card.
- Old card still there and the card page opened for the first one only: the second stays on the old card, as nobody chose the new one for it.

## When is a card deleted at iyzico?
- The replaced card after the new one paid, and the card of a cancelled subscription: only when no other live subscription is charged to it, from whichever order (`pg_subscription_card_is_shared()`). Before, a cancel looked at the same order only.
- Stripe lets go of all cards of its Customer, so there any live subscription of the same order or the same Customer keeps them.
- The other subscriptions are those of the same account or the same order (`pg_subscription_cards_elsewhere()`); a guest has only the order.

## What if another subscription's card cannot be read?
- It could be any card of the wallet: the stored card is charged if it is there, else the renewal fails; nothing is deleted.

## Tested?
- `tests/payment_iyzico_test.php`, `tests/subscriptions_renewal_test.php`, `tests/subscriptions_account_test.php` with stand-ins. No run against iyzico: that a removed card leaves the wallet's list at once, and that a card entered again gets a new token, follow its documentation.

Related: docs/memory/commerce/subscriptions-iyzico.md, docs/memory/commerce/subscriber-card-expires-hunt.md, docs/memory/commerce/subscriptions-save-card-iyzico.md
