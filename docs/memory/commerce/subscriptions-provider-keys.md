---
name: subscriptions-provider-keys
description: Subscriptions of a payment service without working keys: the renewal waits (no try, no customer mail), the alert names it, one period is charged once the keys are back; the old provider shown
module: subscription_renewal, subscriptions, subscriptions_operator
---

## What happens to a renewal whose payment service has no keys?
- Decided in #19409 (option 1): the row waits as it is, as one whose stored card does not open (`subscriptions-unreadable-card.md`): status, tries and `next_charge_at` stay, no event, no customer mail, no end. Before, it became "Payment due" and ended after the 1/3/7 days.
- The next run with the keys back charges one period and skips the missed ones (`pg_subscription_renewal_next_at()`). A row in "Payment due" from before waits too and is active again once paid; an ended one stays ended.
- Cancelled or paused meanwhile: never due, never charged.

## When are keys missing, before the service is asked?
- `pg_subscription_renewal_keys_missing($driver)`, one function for every driver, called through `pg_subscription_renewal_wait_reason()`.
- iyzico: either of its two keys (both sign a request). Stripe: the secret key; without the publishable key alone renewals go on. An add-on: any key it requires. A driver no longer installed: always. A key this site's encryption key does not open counts as missing.
- A service that no longer takes the store's new payments is still asked: the subscription stays with who keeps the card.

## Which answers of a service are about the keys?
- A driver says so with `raw.keys` on a failure, only when certain (`includes/payments/driver.php`); `pg_subscription_renewal_keys_refused()` reads it, never on an unclear answer.
- Stripe: 401 and 403 with Stripe's own error body = `refused`; `resource_missing` that says the Customer exists in live mode while a test key was used = `mode`. The other way round (a trial's subscription under live keys) and a plain "No such customer" wait for a new card: `subscriptions-card-of-earlier-account.md`.
- iyzico: error codes 1000 to 1009, its authentication group. 1001 is also what live keys get in Mode Test. "cardUserKey not found" (3005) waits for a new card (same file).
- A service not reached waits the same way (`subscriptions-renewal-not-sent.md`). `refused` stops asking that service for the rest of the run; `mode` holds only that row. A waiting row takes no place of the run's 200.

## Who is told?
- The alert `renewals_waiting`, one a reason and service (its subject), so keys that go missing in the week after another alert are still told. The sentence keeps the language of the run.
- "Update card" (My Account, mail link): "cannot be changed online at the moment. Please contact us.", without a button to try again, also for a card that does not open (result `shop`); not when it can move to the service of now.
- A waiting due row gets no price change mail.

## Where is the old provider shown?
- Under Payment Gateway (Site Settings › Ecommerce): one line a service that charges running subscriptions and is not the chosen gateway (`pg_subscription_left_drivers_html()`, count `pg_subscription_driver_running()`); `backend.src.js` follows the choice before Save.
- Subscriptions: a "Payment service" column (Excel too) and filter (`driver` in the address), and on the subscription's page, by `pg_subscription_driver_name()`; an add-on that is gone reads "<key> (not installed)".
- "Update card" brings a subscription over to the new service: `subscriptions-card-moves-service.md`.

Tests: `tests/subscription_provider_keys_test.php`.
Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/payment-provider-changed-hunt.md, docs/memory/commerce/subscriptions-operator-screen.md
