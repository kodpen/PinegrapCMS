---
name: subscriptions-unreadable-card
description: A due renewal whose stored card this site's encryption key does not open (backup restored with a new key) waits as it is; staff get the alert "Subscription renewals are waiting"
module: subscription_renewal
---

## What happens to a renewal whose card does not open?
- Architect (2026-12-23): the site not opening its own stored card is not the customer's failed payment, so the row waits as it is: status, tries and `next_charge_at` stay, the 1/3/7 days do not run, the subscription does not end, no event and no customer mail.
- `pg_subscription_renewal_run_row()` answers `waiting` before anything else is read or charged. Before, the driver's "The subscription has no stored card." counted as a refusal, up to `ended` (#18306).
- When `config.php` holds the earlier key again, the next run charges it: one period, the missed ones are skipped (`pg_subscription_renewal_next_at()`).

## What counts as unreadable?
- `pg_subscription_renewal_card_unreadable()`: `card_ref` has a sealed shape and `pg_ssl_keys_open()` gives null. For `pgenc2:` that is a failed tag; an empty or plain `card_ref` is not sealed and goes to the driver as before.
- Accepted limit: an older value (AES-256-CBC, no tag) opens to meaningless bytes under a wrong key about once in 256; it goes to the payment service and fails as a refusal. The daily re-seal moves older values to the tagged form (`core/sealed-values-daily-reseal.md`).

## Who is told?
- Staff only: the operations alert `renewals_waiting`, "Subscription renewals are waiting", with how many due rows wait and why; opens Subscriptions. Its `window` is a week, as the job is daily. With operations alerts off, the same sentence goes to the Site Log at each run.
- The sentence must stay under the alert's 250 characters in Turkish too (the test holds it).
- A waiting row gets no price change mail either (`pg_subscription_price_notice_run_row()`); it is told once the card opens.

## Why does the run walk by the last row read?
- Waiting rows stay the oldest due ones. The batch query starts after the last row's `next_charge_at` and id, and they do not count towards the run's 200, else 25 of them would keep every row behind them from being charged. The walk goes past the 200 only to count them.

## What does not work until the key is back?
- "Update card" in My Account and from the signed mail link needs the opened `card_ref` (the service's customer id), so a customer cannot replace such a card and is asked to contact the shop, unless it moves to another service (`subscriptions-card-moves-service.md`).

Tests: `tests/subscription_unreadable_card_test.php`.
Related: docs/memory/commerce/subscriptions-provider-keys.md, docs/memory/commerce/subscriptions-renewal.md, docs/memory/core/sealed-values-census.md, docs/memory/platform/ops-alerts.md
