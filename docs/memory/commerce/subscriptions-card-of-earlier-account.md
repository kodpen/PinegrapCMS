---
name: subscriptions-card-of-earlier-account
description: A subscription whose card belongs to an earlier account of the same service (a shop changed its Stripe or iyzico account): the renewal waits, the customer saves a new card, the shop sees it
module: subscription_card_account, subscription_card_move, subscription_renewal
---

## How is a card of another account recognised?
- The driver says it with `raw.account = 'other'` (contract in `includes/payments/driver.php`); `pg_subscription_card_other_account()` is the one reader.
- Stripe: `resource_missing` about the customer ("No such customer"). A customer deleted by hand and one of the other mode answer the same and need the same: a new card. A missing payment method of a known customer stays a refused card. "Exists in live mode, but a test mode key was used" stays `raw.keys`.
- iyzico: 3005, the wallet (cardUserKey) is not found. 3006, a card missing from a known wallet, stays a refused card.
- PayPal, PayTR, Pay with iyzico and the legacy gateways keep no card that is charged from here.

## What happens to the renewal?
- It waits like one whose keys are missing: no charge is sent, status, tries and `next_charge_at` stay, it never ends on that answer. The run asks again each day; with a new card (or the earlier keys back) one period is charged, the missed ones are not.
- One `card_unknown` event and one customer mail a date; again only after a saved card that the service does not have either. No webhook: no payment failed.
- Before (#23009): "No such customer" and 3005 counted as a refused card, and the 1/3/7 days ended the subscription.

## Can a period be charged twice?
- A charge sent under the earlier keys and not answered is asked at the new account, whose list is empty. `renewal_result` says `none` only when the customer or wallet is there, else `unclear`: the row stays held and staff settle it (`subscriptions-held-settled-in-panel.md`); the rule of `subscriptions-held-renewal.md` on its end holds.
- While it is open the card page is not opened (`busy`).

## How does the customer save a new card?
- "Update card" and the mail's link ask `update_card` first; on the marker `pg_subscription_card_open_new()` opens `new_card` at the same service. The rest is the move of `subscriptions-card-moves-service.md`: event `card_moved` "stripe > stripe", shown as "Saved again at Stripe".
- Nothing is forgotten at the service: the old card is not in this account. Two subscriptions on one card are saved one by one.

## Who is told what?
- Customer: `pg_subscription_card_unknown_text()` (the card was not refused, save it again) in My Account, on the card page and in the `subscription_failed` mail as the field `subscription_card_reason`; a text without the field gets it at its end.
- Shop: the alert `renewals_waiting` from the first day, a note on the subscription's page, a line under the status in the list, the history.

## What stays open?
- Keys of a wrong account saved by mistake: each customer due on that day gets the mail; with the right keys back they are charged with no new card.
- A subscription that ended before the change stays ended.

Tests: `tests/subscription_card_account_test.php`, `tests/subscription_renewal_ask_test.php`; no run against the real services.
Related: docs/memory/commerce/subscriptions-card-moves-service.md, docs/memory/commerce/subscriptions-renewal-not-sent.md, docs/memory/commerce/subscriptions-provider-keys.md
