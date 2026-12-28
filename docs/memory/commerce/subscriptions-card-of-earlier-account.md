---
name: subscriptions-card-of-earlier-account
description: A subscription whose card belongs to an earlier account of the same service (a shop changed its Stripe or iyzico account): the renewal waits, the customer saves a new card, the shop sees it
module: subscription_card_move, subscription_renewal
---

## How is a card of another account recognised?
- The driver says it with `raw.account = 'other'` (contract in `includes/payments/driver.php`); `pg_subscription_card_other_account()` is the one reader.
- Stripe: `resource_missing` about the customer ("No such customer"). A customer deleted by hand and one of the other mode answer the same and need the same: a new card. A missing payment method of a known customer stays a refused card. "Exists in live mode, but a test mode key was used" stays `raw.keys`.
- iyzico: 3005, the wallet (cardUserKey) is not found. 3006, a card missing from a known wallet, stays a refused card.

## What happens to the renewal?
- It waits like one whose keys are missing: no charge is sent, status, tries and `next_charge_at` stay, it never ends on that answer. The run asks again each time; with a new card (or the earlier keys back) one period is charged.
